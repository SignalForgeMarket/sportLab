import type { LucideIcon } from 'lucide-react';
import {
    Download,
    Dribbble,
    Goal,
    Snowflake,
    Star,
    Trophy,
    Users,
} from 'lucide-react';
import { index as users } from '@/routes/admin/users';
import { exportMethod, favorites, sport } from '@/routes/analysis';
import type { NavItem } from '@/types';
import { translate } from './i18n';
import type { Language } from '@/hooks/use-language';

// The sports of the side menu, in the same order as
// AnalysisCenter::CATEGORIES. Each one is its own page.
export const SPORTS: { category: string; title: string; icon: LucideIcon }[] = [
    { category: 'football', title: 'Football', icon: Trophy },
    { category: 'basketball', title: 'Basketball', icon: Dribbble },
    { category: 'hockey', title: 'Hockey', icon: Snowflake },
    { category: 'soccer', title: 'Soccer', icon: Goal },
];

export function sportNavItems(language: Language): NavItem[] {
    return SPORTS.map((item) => ({
        title: translate(language, item.title),
        href: sport(item.category),
        icon: item.icon,
    }));
}

/** The shared favorites of every sport. */
export function favoritesNavItem(language: Language): NavItem {
    return {
        title: translate(language, 'Favorites'),
        href: favorites(),
        icon: Star,
    };
}

/** The administration pages of the side menu (admins only). */
export function adminNavItems(language: Language): NavItem[] {
    return [
        {
            title: translate(language, 'Export data'),
            href: exportMethod(),
            icon: Download,
        },
        { title: translate(language, 'Users'), href: users(), icon: Users },
    ];
}
