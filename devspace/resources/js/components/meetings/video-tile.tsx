import { MicOff, MonitorUp } from 'lucide-react';
import { useEffect, useRef } from 'react';

import { UserAvatar } from '@/components/devspace/shared';
import { cn } from '@/lib/utils';

interface VideoTileProps {
    stream?: MediaStream | null;
    name: string;
    avatarUrl?: string | null;
    isLocal?: boolean;
    micOn?: boolean;
    sharing?: boolean;
    speaking?: boolean;
}

export function VideoTile({ stream, name, avatarUrl, isLocal, micOn = true, sharing, speaking }: VideoTileProps) {
    const videoRef = useRef<HTMLVideoElement>(null);
    const hasVideo = Boolean(stream && stream.getVideoTracks().some((track) => track.enabled && track.readyState === 'live'));

    useEffect(() => {
        if (videoRef.current && stream) {
            videoRef.current.srcObject = stream;
        }
    }, [stream]);

    return (
        <div className={cn('group relative aspect-video overflow-hidden rounded-xl bg-slate-900 ring-1 ring-white/10', speaking && 'ring-2 ring-emerald-400')}>
            <video
                ref={videoRef}
                autoPlay
                playsInline
                muted={isLocal}
                className={cn('h-full w-full object-cover', !hasVideo && 'hidden')}
            />
            {!hasVideo && (
                <div className="absolute inset-0 flex flex-col items-center justify-center gap-2">
                    <UserAvatar user={{ id: 0, name, avatar_url: avatarUrl }} className="size-14 text-lg" />
                    <p className="text-xs text-slate-300">{name}</p>
                </div>
            )}
            <div className="absolute inset-x-0 bottom-0 flex items-center justify-between bg-gradient-to-t from-black/70 to-transparent px-2.5 py-2">
                <span className="truncate text-[11px] font-medium text-white">
                    {name} {isLocal && <span className="text-white/60">(you)</span>}
                </span>
                <span className="flex items-center gap-1">
                    {sharing && <MonitorUp className="size-3.5 text-emerald-300" />}
                    {!micOn && <MicOff className="size-3.5 text-red-400" />}
                </span>
            </div>
        </div>
    );
}
