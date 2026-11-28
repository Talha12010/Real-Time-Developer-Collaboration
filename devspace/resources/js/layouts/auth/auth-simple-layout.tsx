import AppLogoIcon from '@/components/app-logo-icon';
import { Link } from '@inertiajs/react';

interface AuthLayoutProps {
    children: React.ReactNode;
    name?: string;
    title?: string;
    description?: string;
}

export default function AuthSimpleLayout({ children, title, description }: AuthLayoutProps) {
    return (
        <div className="flex min-h-svh bg-slate-950 text-white">
            <div className="hidden flex-1 flex-col justify-between overflow-hidden p-12 lg:flex">
                <Link href={route('home')} className="flex items-center gap-3 text-lg font-semibold tracking-tight">
                    <span className="flex size-9 items-center justify-center rounded-xl bg-cyan-400 text-slate-950 shadow-lg shadow-cyan-400/20">
                        <AppLogoIcon className="size-5 fill-current" />
                    </span>
                    DevSpace
                </Link>
                <div className="max-w-lg">
                    <p className="mb-5 text-sm font-medium uppercase tracking-[0.25em] text-cyan-300">Build together</p>
                    <h2 className="text-5xl leading-tight font-semibold tracking-tight">Your team&apos;s workspace for shipping better code.</h2>
                    <p className="mt-6 max-w-md text-lg leading-8 text-slate-400">Collaborate, communicate, and deploy from one focused developer workspace.</p>
                </div>
                <p className="text-sm text-slate-500">Real-time collaboration for modern engineering teams.</p>
            </div>
            <div className="flex w-full items-center justify-center bg-slate-50 px-6 py-12 text-slate-950 lg:w-[46%] lg:max-w-[560px] lg:px-12">
                <div className="w-full max-w-md">
                    <div className="mb-8 flex items-center gap-3 lg:hidden">
                        <span className="flex size-9 items-center justify-center rounded-xl bg-cyan-400 text-slate-950">
                            <AppLogoIcon className="size-5 fill-current" />
                        </span>
                        <span className="text-lg font-semibold">DevSpace</span>
                    </div>
                    <div className="mb-8 space-y-2">
                        <h1 className="text-3xl font-semibold tracking-tight">{title}</h1>
                        <p className="text-sm text-slate-500">{description}</p>
                    </div>
                    {children}
                </div>
            </div>
        </div>
    );
}
