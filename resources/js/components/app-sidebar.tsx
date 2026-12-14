import { Link, usePage } from '@inertiajs/react';
import AppLogo from '@/components/app-logo';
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
import { analysis } from '@/routes';
import { useT } from '@/components/analysis/i18n';
import {
    adminNavItems,
    favoritesNavItem,
    sportNavItems,
} from '@/components/analysis/sports';

export function AppSidebar() {
    const { t, language } = useT();
    const { auth } = usePage().props;

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={analysis()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain
                    items={[favoritesNavItem(language)]}
                    label={t('Dashboard')}
                />
                <NavMain items={sportNavItems(language)} label={t('Sports')} />
                {auth.isAdmin && (
                    <NavMain
                        items={adminNavItems(language)}
                        label={t('Administration')}
                    />
                )}
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
