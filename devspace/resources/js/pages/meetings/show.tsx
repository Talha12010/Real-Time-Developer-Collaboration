import { Head, router, usePage } from '@inertiajs/react';
import { useEcho } from '@laravel/echo-react';
import { Copy, LogOut, MessageSquare, Mic, MicOff, MonitorUp, PhoneOff, ScreenShare, Send, Users, Video, VideoOff } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';

import { UserAvatar } from '@/components/devspace/shared';
import { VideoTile } from '@/components/meetings/video-tile';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { toast } from '@/components/ui/toast';
import AppLayout from '@/layouts/app-layout';
import { api, errorMessage } from '@/lib/api';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem, type SharedData } from '@/types';
import type { ChatMessage } from '@/types/devspace';

interface Participant {
    id: number;
    user_id: number;
    name?: string | null;
    avatar_url?: string | null;
    role: string;
    status: string;
    audio_enabled?: boolean;
    video_enabled?: boolean;
}

interface MeetingDetail {
    id: number;
    title: string;
    description?: string | null;
    room_code?: string;
    type: string;
    status: string;
    host?: { id: number; name: string; avatar_url?: string | null } | null;
    scheduled_at?: string | null;
    participants: Participant[];
    ice_servers: RTCIceServer[];
    chat_id?: number | null;
}

interface SignalPayload {
    from_user_id: number;
    to_user_id: number;
    type: 'offer' | 'answer' | 'ice-candidate';
    sdp?: string | null;
    candidate?: RTCIceCandidateInit | null;
}

export default function MeetingRoom({ meeting: initialMeeting }: { meeting: MeetingDetail }) {
    const page = usePage<SharedData>();
    const userId = page.props.auth.user.id;
    const meeting = initialMeeting;

    const [participants, setParticipants] = useState<Participant[]>(initialMeeting.participants ?? []);
    const [remoteStreams, setRemoteStreams] = useState<Record<number, MediaStream>>({});
    const [localStream, setLocalStream] = useState<MediaStream | null>(null);
    const [screenStream, setScreenStream] = useState<MediaStream | null>(null);
    const [micOn, setMicOn] = useState(true);
    const [camOn, setCamOn] = useState(false);
    const [sharing, setSharing] = useState(false);
    const [joined, setJoined] = useState(false);
    const [ended, setEnded] = useState(initialMeeting.status === 'ended');
    const [error, setError] = useState<string | null>(null);
    const [chatOpen, setChatOpen] = useState(false);
    const [messages, setMessages] = useState<ChatMessage[]>([]);
    const [draft, setDraft] = useState('');
    const [sending, setSending] = useState(false);

    const localStreamRef = useRef<MediaStream | null>(null);
    const cameraTrackRef = useRef<MediaStreamTrack | null>(null);
    const screenTrackRef = useRef<MediaStreamTrack | null>(null);
    const peersRef = useRef<Map<number, RTCPeerConnection>>(new Map());
    const pendingCandidatesRef = useRef<Map<number, RTCIceCandidateInit[]>>(new Map());
    const joinedRef = useRef(false);
    const chatEndRef = useRef<HTMLDivElement>(null);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Meetings', href: '/meetings' },
        { title: meeting.title, href: `/meetings/${meeting.id}` },
    ];

    const sendSignal = useCallback(
        async (toUserId: number, type: SignalPayload['type'], sdp?: string | null, candidate?: RTCIceCandidateInit | null) => {
            try {
                await api.post(`/api/meetings/${meeting.id}/signal`, {
                    to_user_id: toUserId,
                    type,
                    sdp: sdp ?? null,
                    candidate: candidate ?? null,
                });
            } catch {
                // signaling retries are handled by renegotiation on reconnect
            }
        },
        [meeting.id],
    );

    const createPeer = useCallback(
        (remoteUserId: number): RTCPeerConnection => {
            const existing = peersRef.current.get(remoteUserId);
            if (existing) return existing;

            const pc = new RTCPeerConnection({ iceServers: meeting.ice_servers });
            const stream = localStreamRef.current;
            if (stream) {
                stream.getTracks().forEach((track) => pc.addTrack(track, stream));
            }

            pc.onicecandidate = (event) => {
                if (event.candidate) {
                    void sendSignal(remoteUserId, 'ice-candidate', null, event.candidate.toJSON());
                }
            };

            pc.ontrack = (event) => {
                const [streamFromEvent] = event.streams;
                setRemoteStreams((current) => ({
                    ...current,
                    [remoteUserId]: streamFromEvent ?? new MediaStream([event.track]),
                }));
            };

            pc.onconnectionstatechange = () => {
                if (pc.connectionState === 'failed') {
                    pc.restartIce();
                }
            };

            peersRef.current.set(remoteUserId, pc);
            return pc;
        },
        [meeting.ice_servers, sendSignal],
    );

    const offerTo = useCallback(
        async (remoteUserId: number) => {
            const pc = createPeer(remoteUserId);
            const offer = await pc.createOffer();
            await pc.setLocalDescription(offer);
            await sendSignal(remoteUserId, 'offer', pc.localDescription?.sdp ?? null);
        },
        [createPeer, sendSignal],
    );

    const handleSignal = useCallback(
        async (signal: SignalPayload) => {
            if (signal.to_user_id !== userId) return;
            const from = signal.from_user_id;

            if (signal.type === 'offer') {
                const pc = createPeer(from);
                await pc.setRemoteDescription({ type: 'offer', sdp: signal.sdp ?? '' });
                const queued = pendingCandidatesRef.current.get(from) ?? [];
                for (const candidate of queued) {
                    await pc.addIceCandidate(candidate).catch(() => {});
                }
                pendingCandidatesRef.current.delete(from);
                const answer = await pc.createAnswer();
                await pc.setLocalDescription(answer);
                await sendSignal(from, 'answer', pc.localDescription?.sdp ?? null);
            } else if (signal.type === 'answer') {
                const pc = peersRef.current.get(from);
                if (pc && pc.signalingState === 'have-local-offer') {
                    await pc.setRemoteDescription({ type: 'answer', sdp: signal.sdp ?? '' });
                }
            } else if (signal.type === 'ice-candidate' && signal.candidate) {
                const pc = peersRef.current.get(from);
                if (pc && pc.remoteDescription) {
                    await pc.addIceCandidate(signal.candidate).catch(() => {});
                } else {
                    const queued = pendingCandidatesRef.current.get(from) ?? [];
                    queued.push(signal.candidate);
                    pendingCandidatesRef.current.set(from, queued);
                }
            }
        },
        [createPeer, sendSignal, userId],
    );

    const signalRef = useRef(handleSignal);
    useEffect(() => {
        signalRef.current = handleSignal;
    }, [handleSignal]);

    const closePeer = useCallback((remoteUserId: number) => {
        const pc = peersRef.current.get(remoteUserId);
        if (pc) {
            pc.close();
            peersRef.current.delete(remoteUserId);
        }
        setRemoteStreams((current) => {
            const next = { ...current };
            delete next[remoteUserId];
            return next;
        });
    }, []);

    const cleanupMedia = useCallback(() => {
        localStreamRef.current?.getTracks().forEach((track) => track.stop());
        localStreamRef.current = null;
        screenTrackRef.current?.stop();
        screenTrackRef.current = null;
        cameraTrackRef.current = null;
        peersRef.current.forEach((pc) => pc.close());
        peersRef.current.clear();
        pendingCandidatesRef.current.clear();
        setLocalStream(null);
        setScreenStream(null);
        setSharing(false);
        setRemoteStreams({});
    }, []);

    useEffect(() => {
        let cancelled = false;

        const start = async () => {
            let stream: MediaStream | null = null;

            try {
                stream = await navigator.mediaDevices.getUserMedia({
                    audio: true,
                    video: meeting.type !== 'audio',
                });
            } catch {
                try {
                    stream = await navigator.mediaDevices.getUserMedia({ audio: true });
                } catch {
                    stream = null;
                }
            }

            if (cancelled) {
                stream?.getTracks().forEach((track) => track.stop());
                return;
            }

            if (stream) {
                localStreamRef.current = stream;
                cameraTrackRef.current = stream.getVideoTracks()[0] ?? null;
                setLocalStream(stream);
                setCamOn(stream.getVideoTracks().length > 0);
            } else {
                setError('Camera and microphone are unavailable. You can still watch, listen, and use the meeting chat.');
            }

            try {
                const response = await api.post<{ meeting: MeetingDetail }>(`/api/meetings/${meeting.id}/join`);
                if (cancelled) return;
                setParticipants(response.meeting.participants ?? []);
                setJoined(true);
                joinedRef.current = true;

                const others = (response.meeting.participants ?? []).filter((participant) => participant.user_id !== userId && participant.status === 'joined');
                window.setTimeout(() => {
                    others.forEach((participant) => void offerTo(participant.user_id));
                }, 700);
            } catch (err) {
                setError(errorMessage(err));
            }
        };

        void start();

        return () => {
            cancelled = true;
            const wasJoined = joinedRef.current;
            joinedRef.current = false;
            cleanupMedia();
            if (wasJoined) {
                void api.post(`/api/meetings/${meeting.id}/leave`).catch(() => {});
            }
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [meeting.id]);

    useEcho<{ payload: SignalPayload }>(
        `meeting.${meeting.id}`,
        'meeting.signal',
        (event) => void signalRef.current(event.payload),
        [meeting.id],
    );

    useEcho<{ payload: { action: string; participant: Participant } }>(
        `meeting.${meeting.id}`,
        'meeting.participant',
        (event) => {
            const { action, participant } = event.payload;
            if (participant.user_id === userId) return;

            setParticipants((current) => {
                const exists = current.some((entry) => entry.user_id === participant.user_id);
                if (action === 'joined') {
                    return exists ? current.map((entry) => (entry.user_id === participant.user_id ? participant : entry)) : [...current, participant];
                }
                return current.map((entry) => (entry.user_id === participant.user_id ? { ...entry, status: participant.status } : entry));
            });

            if (action === 'left') {
                closePeer(participant.user_id);
            }
        },
        [meeting.id, userId, closePeer],
    );

    useEcho<{ payload: { meeting_id: number } }>(
        `meeting.${meeting.id}`,
        'meeting.ended',
        () => {
            setEnded(true);
            cleanupMedia();
        },
        [meeting.id, cleanupMedia],
    );

    useEffect(() => {
        if (!meeting.chat_id) return;

        api.get<{ messages: ChatMessage[] }>(`/api/chats/${meeting.chat_id}/messages`, { limit: 80 })
            .then((response) => setMessages(response.messages))
            .catch(() => {});

        void api.post(`/api/chats/${meeting.chat_id}/read`).catch(() => {});
    }, [meeting.chat_id]);

    useEcho<{ payload: ChatMessage }>(
        meeting.chat_id ? `chat.${meeting.chat_id}` : 'chat.none',
        'message.sent',
        (event) => {
            setMessages((current) => (current.some((message) => message.id === event.payload.id) ? current : [...current, event.payload]));
        },
        [meeting.chat_id],
    );

    useEffect(() => {
        chatEndRef.current?.scrollIntoView({ behavior: 'smooth' });
    }, [messages.length, chatOpen]);

    const toggleMic = () => {
        const next = !micOn;
        localStreamRef.current?.getAudioTracks().forEach((track) => {
            track.enabled = next;
        });
        setMicOn(next);
    };

    const toggleCam = () => {
        if (!cameraTrackRef.current) return;
        const next = !camOn;
        cameraTrackRef.current.enabled = next;
        setCamOn(next);
    };

    const stopShare = useCallback(async () => {
        screenTrackRef.current?.stop();
        screenTrackRef.current = null;
        setScreenStream(null);
        setSharing(false);
        const camera = cameraTrackRef.current;
        await Promise.all(
            [...peersRef.current.values()].map((pc) => {
                const sender = pc.getSenders().find((entry) => entry.track?.kind === 'video');
                return sender?.replaceTrack(camera ?? null);
            }),
        );
    }, []);

    const shareScreen = async () => {
        if (sharing) {
            await stopShare();
            return;
        }

        try {
            const display = await navigator.mediaDevices.getDisplayMedia({ video: true });
            const track = display.getVideoTracks()[0];
            screenTrackRef.current = track;
            setScreenStream(display);
            setSharing(true);
            track.onended = () => void stopShare();

            await Promise.all(
                [...peersRef.current.values()].map((pc) => {
                    const sender = pc.getSenders().find((entry) => entry.track?.kind === 'video');
                    return sender?.replaceTrack(track);
                }),
            );
        } catch {
            toast({ title: 'Screen sharing was cancelled', variant: 'default' });
        }
    };

    const leave = async () => {
        try {
            await api.post(`/api/meetings/${meeting.id}/leave`);
        } catch {
            // ignore
        }
        cleanupMedia();
        router.visit('/meetings');
    };

    const endMeeting = async () => {
        try {
            await api.post(`/api/meetings/${meeting.id}/end`);
            cleanupMedia();
            router.visit('/meetings');
        } catch (err) {
            toast({ title: 'Could not end meeting', description: errorMessage(err), variant: 'error' });
        }
    };

    const copyLink = async () => {
        try {
            await navigator.clipboard.writeText(window.location.href);
            toast({ title: 'Meeting link copied', variant: 'success' });
        } catch {
            toast({ title: 'Could not copy link', variant: 'error' });
        }
    };

    const sendMessage = async () => {
        if (!draft.trim() || !meeting.chat_id) return;
        setSending(true);
        try {
            const response = await api.post<{ message: ChatMessage }>(`/api/chats/${meeting.chat_id}/messages`, { body: draft.trim() });
            setMessages((current) => (current.some((message) => message.id === response.message.id) ? current : [...current, response.message]));
            setDraft('');
        } catch (err) {
            toast({ title: 'Could not send message', description: errorMessage(err), variant: 'error' });
        } finally {
            setSending(false);
        }
    };

    const activeParticipants = participants.filter((participant) => participant.status === 'joined');
    const isHost = meeting.host?.id === userId;
    const gridColumns = activeParticipants.length <= 1 ? 'grid-cols-1' : activeParticipants.length <= 4 ? 'grid-cols-2' : 'grid-cols-2 xl:grid-cols-3';

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${meeting.title} · Meeting`} />
            <div className="flex h-[calc(100svh-5rem)] flex-col overflow-hidden bg-slate-950 text-slate-100">
                <div className="flex flex-wrap items-center gap-2 border-b border-white/10 px-4 py-2">
                    <div className="min-w-0">
                        <p className="truncate text-sm font-semibold">{meeting.title}</p>
                        <p className="text-[11px] text-slate-400">
                            {joined ? `${activeParticipants.length} participant${activeParticipants.length === 1 ? '' : 's'}` : 'Connecting…'}
                            {meeting.room_code ? ` · ${meeting.room_code}` : ''}
                        </p>
                    </div>
                    <div className="ml-auto flex items-center gap-2">
                        <Button size="sm" variant="ghost" className="h-8 gap-1.5 text-xs text-slate-300 hover:bg-white/10 hover:text-white" onClick={copyLink}>
                            <Copy className="size-3.5" /> Copy link
                        </Button>
                        <Button size="sm" variant="ghost" className="h-8 gap-1.5 text-xs text-slate-300 hover:bg-white/10 hover:text-white" onClick={() => setChatOpen((value) => !value)}>
                            <MessageSquare className="size-3.5" /> Chat
                        </Button>
                        {isHost && (
                            <Button size="sm" variant="destructive" className="h-8 text-xs" onClick={endMeeting}>
                                <PhoneOff className="size-3.5" /> End meeting
                            </Button>
                        )}
                    </div>
                </div>

                <div className="flex min-h-0 flex-1">
                    <div className="relative flex min-w-0 flex-1 flex-col p-3">
                        {ended ? (
                            <div className="flex flex-1 flex-col items-center justify-center gap-3">
                                <PhoneOff className="size-10 text-slate-500" />
                                <p className="text-lg font-semibold">This meeting has ended</p>
                                <Button variant="outline" onClick={() => router.visit('/meetings')}>
                                    Back to meetings
                                </Button>
                            </div>
                        ) : (
                            <>
                                {error && <div className="mb-2 rounded-lg border border-amber-500/30 bg-amber-500/10 px-3 py-2 text-xs text-amber-200">{error}</div>}
                                <div className={cn('grid flex-1 auto-rows-fr gap-3 overflow-auto', gridColumns)}>
                                    {activeParticipants.length === 0 && <div className="flex items-center justify-center text-sm text-slate-400">Waiting for participants…</div>}
                                    {activeParticipants.map((participant) => {
                                        const local = participant.user_id === userId;
                                        const stream = local ? (screenStream ?? localStream) : (remoteStreams[participant.user_id] ?? null);
                                        return (
                                            <VideoTile
                                                key={participant.user_id}
                                                stream={stream}
                                                name={participant.name ?? 'Participant'}
                                                avatarUrl={participant.avatar_url}
                                                isLocal={local}
                                                micOn={local ? micOn : true}
                                                sharing={local && sharing}
                                            />
                                        );
                                    })}
                                </div>

                                <div className="mt-3 flex items-center justify-center gap-2">
                                    <Button
                                        variant={micOn ? 'secondary' : 'destructive'}
                                        className="size-11 rounded-full"
                                        onClick={toggleMic}
                                        title={micOn ? 'Mute microphone' : 'Unmute microphone'}
                                    >
                                        {micOn ? <Mic className="size-5" /> : <MicOff className="size-5" />}
                                    </Button>
                                    <Button
                                        variant={camOn ? 'secondary' : 'destructive'}
                                        className="size-11 rounded-full"
                                        onClick={toggleCam}
                                        title={camOn ? 'Turn camera off' : 'Turn camera on'}
                                        disabled={!cameraTrackRef.current}
                                    >
                                        {camOn ? <Video className="size-5" /> : <VideoOff className="size-5" />}
                                    </Button>
                                    <Button variant={sharing ? 'default' : 'secondary'} className="size-11 rounded-full" onClick={shareScreen} title="Share screen">
                                        {sharing ? <ScreenShare className="size-5" /> : <MonitorUp className="size-5" />}
                                    </Button>
                                    <Button variant="destructive" className="h-11 gap-2 rounded-full px-4" onClick={leave}>
                                        <LogOut className="size-5" /> Leave
                                    </Button>
                                </div>
                            </>
                        )}
                    </div>

                    {chatOpen && (
                        <aside className="flex w-80 shrink-0 flex-col border-l border-white/10 bg-slate-900">
                            <div className="flex items-center justify-between border-b border-white/10 px-3 py-2">
                                <span className="flex items-center gap-1.5 text-xs font-semibold">
                                    <MessageSquare className="size-3.5" /> Meeting chat
                                </span>
                                <span className="flex items-center gap-1 text-[10px] text-slate-400">
                                    <Users className="size-3" /> {activeParticipants.length}
                                </span>
                            </div>
                            <div className="min-h-0 flex-1 space-y-2 overflow-auto p-3">
                                {messages.length === 0 && <p className="text-xs text-slate-500">No messages yet. Say hello.</p>}
                                {messages.map((message) => (
                                    <div key={message.id} className="flex items-start gap-2">
                                        <UserAvatar user={message.user ?? { id: 0, name: '?' }} className="size-6" />
                                        <div className="min-w-0">
                                            <p className="text-[11px] font-medium text-slate-300">{message.user?.name ?? 'User'}</p>
                                            <p className="text-xs break-words text-slate-100">{message.body}</p>
                                        </div>
                                    </div>
                                ))}
                                <div ref={chatEndRef} />
                            </div>
                            <div className="flex items-center gap-1.5 border-t border-white/10 p-2">
                                <Input
                                    value={draft}
                                    onChange={(event) => setDraft(event.target.value)}
                                    onKeyDown={(event) => event.key === 'Enter' && !event.shiftKey && void sendMessage()}
                                    placeholder="Message the meeting"
                                    className="h-8 border-white/10 bg-slate-800 text-xs text-white placeholder:text-slate-500"
                                />
                                <Button size="icon" className="size-8 shrink-0" onClick={sendMessage} disabled={sending || !draft.trim()}>
                                    <Send className="size-3.5" />
                                </Button>
                            </div>
                        </aside>
                    )}
                </div>

                {!joined && !ended && (
                    <div className="pointer-events-none absolute inset-0 flex items-center justify-center bg-slate-950/40">
                        <p className="rounded-lg bg-slate-900 px-4 py-2 text-sm text-slate-200">Joining meeting…</p>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
