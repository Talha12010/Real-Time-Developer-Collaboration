import { Head, router } from '@inertiajs/react';
import { useEcho } from '@laravel/echo-react';
import { Hash, MessageSquare, Paperclip, Search, Send, Smile, UserRound, Users } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';

import { UserAvatar } from '@/components/devspace/shared';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { toast } from '@/components/ui/toast';
import AppLayout from '@/layouts/app-layout';
import { api, errorMessage } from '@/lib/api';
import { formatBytes, relativeTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem, type SharedData } from '@/types';
import type { ChatMessage, ChatSummary, UserSummary } from '@/types/devspace';
import { usePage } from '@inertiajs/react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Messages', href: '/messages' }];

type Filter = 'all' | 'direct' | 'project' | 'organization';

export default function MessagesIndex({ chats: initialChats, selectedChatId }: { chats: ChatSummary[]; selectedChatId?: number | null }) {
    const page = usePage<SharedData>();
    const currentUserId = page.props.auth.user.id;
    const [chats, setChats] = useState(initialChats);
    const [activeId, setActiveId] = useState<number | null>(selectedChatId ?? initialChats[0]?.id ?? null);
    const [messages, setMessages] = useState<ChatMessage[]>([]);
    const [loading, setLoading] = useState(false);
    const [body, setBody] = useState('');
    const [search, setSearch] = useState('');
    const [filter, setFilter] = useState<Filter>('all');
    const [typingUsers, setTypingUsers] = useState<Record<string, { name: string; at: number }>>({});
    const [newChatOpen, setNewChatOpen] = useState(false);
    const [userQuery, setUserQuery] = useState('');
    const [userResults, setUserResults] = useState<UserSummary[]>([]);
    const attachmentsRef = useRef<HTMLInputElement>(null);
    const scrollRef = useRef<HTMLDivElement>(null);
    const typingTimer = useRef<number | null>(null);

    const activeChat = chats.find((chat) => chat.id === activeId) ?? null;

    useEffect(() => {
        if (!activeId) return;

        let active = true;
        setLoading(true);

        api.get<{ messages: ChatMessage[] }>(`/api/chats/${activeId}/messages`, { limit: 60 })
            .then((response) => {
                if (active) {
                    setMessages(response.messages);
                    api.post(`/api/chats/${activeId}/read`).catch(() => {});
                }
            })
            .catch((error) => toast({ title: errorMessage(error), variant: 'error' }))
            .finally(() => active && setLoading(false));

        return () => {
            active = false;
        };
    }, [activeId]);

    useEffect(() => {
        scrollRef.current?.scrollTo({ top: scrollRef.current.scrollHeight, behavior: 'smooth' });
    }, [messages.length]);

    useEffect(() => {
        const query = userQuery.trim();
        if (query.length < 2) {
            setUserResults([]);
            return;
        }

        const timeout = window.setTimeout(() => {
            api.get<{ users: UserSummary[] }>('/api/users', { q: query })
                .then((response) => setUserResults(response.users.filter((user) => user.id !== currentUserId)))
                .catch(() => setUserResults([]));
        }, 250);

        return () => window.clearTimeout(timeout);
    }, [userQuery, currentUserId]);

    useEcho<{ payload: ChatMessage }>(
        activeId ? `chat.${activeId}` : 'chat.none',
        'message.sent',
        (event) => {
            setMessages((current) => (current.some((message) => message.id === event.payload.id) ? current : [...current, event.payload]));
            setChats((current) =>
                current.map((chat) =>
                    chat.id === event.payload.chat_id
                        ? { ...chat, latest_message: { id: event.payload.id, body: event.payload.body, user_name: event.payload.user?.name, created_at: event.payload.created_at } }
                        : chat,
                ),
            );
        },
        [activeId],
    );

    useEcho<{ payload: { user: { id: number; name: string }; typing: boolean } }>(
        activeId ? `chat.${activeId}` : 'chat.none',
        'message.typing',
        (event) => {
            if (event.payload.user.id === currentUserId) return;
            setTypingUsers((current) => ({
                ...current,
                [event.payload.user.id]: { name: event.payload.user.name, at: Date.now() },
            }));
        },
        [activeId],
    );

    useEffect(() => {
        const interval = window.setInterval(() => {
            setTypingUsers((current) => {
                const next: typeof current = {};
                Object.entries(current).forEach(([key, value]) => {
                    if (Date.now() - value.at < 4000) next[key] = value;
                });
                return next;
            });
        }, 1000);

        return () => window.clearInterval(interval);
    }, []);

    const filteredChats = useMemo(() => {
        return chats.filter((chat) => {
            if (filter === 'direct' && chat.type !== 'direct') return false;
            if (filter === 'project' && chat.type !== 'project') return false;
            if (filter === 'organization' && chat.type !== 'organization') return false;
            if (search && !(chat.name ?? '').toLowerCase().includes(search.toLowerCase())) return false;
            return true;
        });
    }, [chats, filter, search]);

    const onTyping = () => {
        if (!activeId) return;
        if (typingTimer.current) return;
        api.post(`/api/chats/${activeId}/typing`, { typing: true }).catch(() => {});
        typingTimer.current = window.setTimeout(() => {
            typingTimer.current = null;
        }, 2500);
    };

    const send = async (files?: FileList | null) => {
        if (!activeId) return;
        if (!body.trim() && !files?.length) return;

        const formData = new FormData();
        if (body.trim()) formData.append('body', body.trim());
        if (files) Array.from(files).forEach((file) => formData.append('attachments[]', file));

        setBody('');

        try {
            const response = await api.post<{ message: ChatMessage }>(`/api/chats/${activeId}/messages`, formData);
            setMessages((current) => (current.some((message) => message.id === response.message.id) ? current : [...current, response.message]));
        } catch (error) {
            toast({ title: errorMessage(error), variant: 'error' });
        }
    };

    const react = async (message: ChatMessage, emoji: string) => {
        try {
            await api.post(`/api/messages/${message.id}/reactions`, { emoji });
            const response = await api.get<{ messages: ChatMessage[] }>(`/api/chats/${activeChat?.id}/messages`, { limit: 60 });
            setMessages(response.messages);
        } catch (error) {
            toast({ title: errorMessage(error), variant: 'error' });
        }
    };

    const startDirect = async (user: UserSummary) => {
        try {
            const response = await api.post<{ chat: ChatSummary }>('/api/chats/direct', { user_id: user.id });
            setChats((current) => (current.some((chat) => chat.id === response.chat.id) ? current : [response.chat, ...current]));
            setActiveId(response.chat.id);
            setNewChatOpen(false);
            setUserQuery('');
        } catch (error) {
            toast({ title: errorMessage(error), variant: 'error' });
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Messages" />
            <div className="flex h-[calc(100vh-4rem)] overflow-hidden rounded-xl border lg:m-4">
                <aside className="flex w-72 shrink-0 flex-col border-r">
                    <div className="space-y-2 border-b p-3">
                        <div className="flex items-center justify-between">
                            <h2 className="text-sm font-semibold">Messages</h2>
                            <Button size="sm" variant="outline" onClick={() => setNewChatOpen(true)}>
                                <MessageSquare className="size-3.5" /> New
                            </Button>
                        </div>
                        <div className="relative">
                            <Search className="text-muted-foreground absolute top-2.5 left-2.5 size-4" />
                            <Input value={search} onChange={(event) => setSearch(event.target.value)} placeholder="Search chats" className="pl-8" />
                        </div>
                        <div className="flex gap-1">
                            {(
                                [
                                    ['all', 'All'],
                                    ['direct', 'DMs'],
                                    ['project', 'Projects'],
                                    ['organization', 'Teams'],
                                ] as Array<[Filter, string]>
                            ).map(([value, label]) => (
                                <button
                                    key={value}
                                    onClick={() => setFilter(value)}
                                    className={cn(
                                        'rounded px-2 py-1 text-[11px] font-medium',
                                        filter === value ? 'bg-primary text-primary-foreground' : 'bg-muted text-muted-foreground',
                                    )}
                                >
                                    {label}
                                </button>
                            ))}
                        </div>
                    </div>

                    <div className="flex-1 overflow-y-auto">
                        {filteredChats.length === 0 && <p className="text-muted-foreground p-4 text-xs">No conversations yet.</p>}
                        {filteredChats.map((chat) => (
                            <button
                                key={chat.id}
                                onClick={() => {
                                    setActiveId(chat.id);
                                    router.visit(`/messages?chat=${chat.id}`, { preserveScroll: true, preserveState: true, replace: true, only: [] });
                                }}
                                className={cn('hover:bg-muted/60 flex w-full items-start gap-2 border-b p-3 text-left', activeId === chat.id && 'bg-muted')}
                            >
                                {chat.type === 'direct' ? (
                                    <UserAvatar user={chat.participants?.find((participant) => participant.id !== currentUserId) ?? chat.participants?.[0]} className="size-8" />
                                ) : (
                                    <span className="bg-primary/10 text-primary flex size-8 items-center justify-center rounded-full">
                                        {chat.type === 'organization' ? <Hash className="size-4" /> : <Users className="size-4" />}
                                    </span>
                                )}
                                <div className="min-w-0 flex-1">
                                    <div className="flex items-center justify-between gap-2">
                                        <p className="truncate text-xs font-medium">{chat.name || 'Conversation'}</p>
                                        {(chat.unread_count ?? 0) > 0 && (
                                            <span className="bg-primary text-primary-foreground rounded-full px-1.5 text-[10px]">{chat.unread_count}</span>
                                        )}
                                    </div>
                                    <p className="text-muted-foreground truncate text-[11px]">
                                        {chat.latest_message?.user_name ? `${chat.latest_message.user_name}: ` : ''}
                                        {chat.latest_message?.body ?? 'No messages yet'}
                                    </p>
                                </div>
                            </button>
                        ))}
                    </div>
                </aside>

                <section className="flex min-w-0 flex-1 flex-col">
                    {activeChat ? (
                        <>
                            <header className="flex items-center justify-between gap-2 border-b p-3">
                                <div className="min-w-0">
                                    <h3 className="flex items-center gap-1 truncate text-sm font-semibold">
                                        {activeChat.type === 'direct' ? <UserRound className="size-4" /> : <Hash className="size-4" />}
                                        {activeChat.name || 'Conversation'}
                                    </h3>
                                    <p className="text-muted-foreground text-[11px]">
                                        {activeChat.participants?.length ?? 0} participants · {activeChat.type}
                                    </p>
                                </div>
                                <div className="flex -space-x-2">
                                    {activeChat.participants?.slice(0, 4).map((participant) => (
                                        <UserAvatar key={participant.id} user={participant} className="size-6 ring-2 ring-background" />
                                    ))}
                                </div>
                            </header>

                            <div ref={scrollRef} className="flex-1 space-y-3 overflow-y-auto p-4">
                                {loading && <p className="text-muted-foreground text-xs">Loading messages…</p>}
                                {!loading && messages.length === 0 && <p className="text-muted-foreground text-xs">No messages yet. Say hello!</p>}
                                {messages.map((message) => {
                                    const mine = message.user?.id === currentUserId;
                                    return (
                                        <div key={message.id} className={cn('flex gap-2', mine && 'flex-row-reverse')}>
                                            <UserAvatar user={message.user} className="size-7" />
                                            <div className={cn('max-w-[70%]', mine && 'items-end text-right')}>
                                                <div className="flex items-center gap-2">
                                                    <span className="text-[11px] font-medium">{message.user?.name ?? 'Someone'}</span>
                                                    <span className="text-muted-foreground text-[10px]">{relativeTime(message.created_at)}</span>
                                                    {message.edited_at && <span className="text-muted-foreground text-[10px]">(edited)</span>}
                                                </div>
                                                {message.parent && (
                                                    <p className="border-muted text-muted-foreground mt-1 border-l-2 pl-2 text-[10px]">
                                                        {message.parent.user_name}: {message.parent.body}
                                                    </p>
                                                )}
                                                <div className={cn('bg-muted mt-1 rounded-lg px-3 py-2 text-sm whitespace-pre-wrap', mine && 'bg-primary text-primary-foreground')}>
                                                    {message.deleted ? <em className="opacity-60">Message deleted</em> : message.body}
                                                </div>
                                                {message.attachments && message.attachments.length > 0 && (
                                                    <div className="mt-1 space-y-1">
                                                        {message.attachments.map((attachment) => (
                                                            <a
                                                                key={attachment.id}
                                                                href={attachment.url}
                                                                target="_blank"
                                                                rel="noreferrer"
                                                                className="text-primary flex items-center gap-1 text-[11px] hover:underline"
                                                            >
                                                                <Paperclip className="size-3" /> {attachment.name} ({formatBytes(attachment.size)})
                                                            </a>
                                                        ))}
                                                    </div>
                                                )}
                                                {message.reactions && message.reactions.length > 0 && (
                                                    <div className={cn('mt-1 flex gap-1', mine && 'justify-end')}>
                                                        {message.reactions.map((reaction) => (
                                                            <button
                                                                key={reaction.emoji}
                                                                onClick={() => react(message, reaction.emoji)}
                                                                className={cn('rounded-full border px-1.5 text-[10px]', reaction.reacted && 'bg-primary/10 border-primary/40')}
                                                            >
                                                                {reaction.emoji} {reaction.count}
                                                            </button>
                                                        ))}
                                                    </div>
                                                )}
                                            </div>
                                        </div>
                                    );
                                })}
                                {Object.keys(typingUsers).length > 0 && (
                                    <p className="text-muted-foreground text-xs italic">
                                        {Object.values(typingUsers)
                                            .map((user) => user.name)
                                            .join(', ')}{' '}
                                        {Object.keys(typingUsers).length === 1 ? 'is' : 'are'} typing…
                                    </p>
                                )}
                            </div>

                            <footer className="border-t p-3">
                                <div className="flex items-end gap-2">
                                    <input
                                        ref={attachmentsRef}
                                        type="file"
                                        multiple
                                        className="hidden"
                                        onChange={(event) => {
                                            send(event.target.files);
                                            event.target.value = '';
                                        }}
                                    />
                                    <Button variant="ghost" size="icon" onClick={() => attachmentsRef.current?.click()} aria-label="Attach files">
                                        <Paperclip className="size-4" />
                                    </Button>
                                    <Input
                                        value={body}
                                        onChange={(event) => {
                                            setBody(event.target.value);
                                            onTyping();
                                        }}
                                        onKeyDown={(event) => {
                                            if (event.key === 'Enter' && !event.shiftKey) {
                                                event.preventDefault();
                                                send();
                                            }
                                        }}
                                        placeholder={`Message ${activeChat.name ?? ''}`}
                                    />
                                    <Button variant="ghost" size="icon" onClick={() => send()} aria-label="Add reaction">
                                        <Smile className="size-4" />
                                    </Button>
                                    <Button onClick={() => send()} disabled={!body.trim()} aria-label="Send">
                                        <Send className="size-4" />
                                    </Button>
                                </div>
                            </footer>
                        </>
                    ) : (
                        <div className="flex flex-1 items-center justify-center">
                            <div className="text-center">
                                <MessageSquare className="text-muted-foreground mx-auto size-8" />
                                <p className="mt-2 text-sm font-medium">Select a conversation</p>
                                <p className="text-muted-foreground text-xs">Or start a new direct message.</p>
                            </div>
                        </div>
                    )}
                </section>
            </div>

            <Dialog open={newChatOpen} onOpenChange={setNewChatOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>New conversation</DialogTitle>
                        <DialogDescription>Search for a teammate to start a direct message.</DialogDescription>
                    </DialogHeader>
                    <Input value={userQuery} onChange={(event) => setUserQuery(event.target.value)} placeholder="Search people by name, username or email" autoFocus />
                    <div className="max-h-64 divide-y overflow-y-auto">
                        {userResults.map((user) => (
                            <button key={user.id} onClick={() => startDirect(user)} className="hover:bg-muted flex w-full items-center gap-2 p-2 text-left">
                                <UserAvatar user={user} className="size-7" />
                                <div className="min-w-0">
                                    <p className="truncate text-xs font-medium">{user.name}</p>
                                    <p className="text-muted-foreground truncate text-[11px]">{user.username ? `@${user.username}` : user.email}</p>
                                </div>
                            </button>
                        ))}
                        {userQuery.length >= 2 && userResults.length === 0 && <p className="text-muted-foreground p-3 text-xs">No users found.</p>}
                    </div>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
