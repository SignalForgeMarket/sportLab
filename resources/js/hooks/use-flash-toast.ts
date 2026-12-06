import { router } from '@inertiajs/react';
import { useEffect } from 'react';
import { toast } from 'sonner';
import { translate } from '@/components/analysis/i18n';
import { useLanguage } from '@/hooks/use-language';
import type { FlashToast } from '@/types/ui';

export function useFlashToast(): void {
    const { language } = useLanguage();

    useEffect(() => {
        return router.on('flash', (event) => {
            const flash = (event as CustomEvent).detail?.flash;
            const data = flash?.toast as FlashToast | undefined;

            if (!data) {
                return;
            }

            toast[data.type](translate(language, data.message));
        });
    }, [language]);
}
