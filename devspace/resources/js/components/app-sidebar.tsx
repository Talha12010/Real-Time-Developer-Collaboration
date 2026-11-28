import { Link } from '@inertiajs/react';
import { Bell, Building2, CheckSquare, FolderKanban, LayoutGrid, MessageSquare, Search, Video } from 'lucide-react';

import { NavFooter } from '@/components/nav-footer';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { type NavItem, type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';

import AppLogo from './app-logo';

export function AppSidebar() {
    const page = usePage<SharedData>();
    const { isCurrentUrl } = useCurrentUrl();
    const unread = page.props.notifications_count ?? 0;

    const mainNavItems: NavItem[] = [
        { title: 'Dashboard', url: '/dashboard', icon: LayoutGrid, isActive: isCurrentUrl('/dashboard') },
        { title: 'Projects', url: '/projects', icon: FolderKanban, isActive: isCurrentUrl('/projects*') },
        { title: 'Tasks', url: '/tasks', icon: CheckSquare, isActive: isCurrentUrl('/tasks*') },
        { title: 'Organizations', url: '/organizations', icon: Building2, isActive: isCurrentUrl('/organizations*') },
        { title: 'Messages', url: '/messages', icon: MessageSquare, isActive: isCurrentUrl('/messages*') },
        { title: 'Meetings', url: '/meetings', icon: Video, isActive: isCurrentUrl('/meetings*') },
        { title: 'Notifications', url: '/notifications', icon: Bell, badge: unread, isActive: isCurrentUrl('/notifications*') },
    ];

    const footerNavItems: NavItem[] = [
        { title: 'Search', url: '/messages', icon: Search },
    ];

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href="/dashboard" prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                    <SidebarMenuItem>
                        <SidebarMenuButton asChild size="sm">
                            <Link href="/projects">
                                <FolderKanban className="size-4" />
                                <span>All projects</span>
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={mainNavItems} />
            </SidebarContent>

            <SidebarFooter>
                <NavFooter items={footerNavItems} className="mt-auto" />
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
