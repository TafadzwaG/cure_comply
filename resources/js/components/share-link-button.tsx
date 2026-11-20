import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { Check, Share2 } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';

export function ShareLinkButton({
    url,
    title,
    className,
    variant = 'outline',
}: {
    url: string;
    title?: string;
    className?: string;
    variant?: 'outline' | 'ghost' | 'default';
}) {
    const [copied, setCopied] = useState(false);

    const share = async () => {
        if (navigator.share) {
            try {
                await navigator.share({
                    title: title ?? document.title,
                    url,
                });

                return;
            } catch (error) {
                if (error instanceof DOMException && error.name === 'AbortError') {
                    return;
                }
            }
        }

        try {
            await navigator.clipboard.writeText(url);
            setCopied(true);
            toast.success('Link copied to clipboard.');
            window.setTimeout(() => setCopied(false), 2000);
        } catch {
            toast.error('Could not copy link.');
        }
    };

    return (
        <Button
            type="button"
            variant={variant}
            size="icon"
            className={cn('rounded-full', className)}
            onClick={share}
            title="Share link"
            aria-label="Share link"
        >
            {copied ? <Check className="size-4" /> : <Share2 className="size-4" />}
        </Button>
    );
}
