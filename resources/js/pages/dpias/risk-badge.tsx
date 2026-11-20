import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';
import { type RiskLevel, riskClasses, riskLabels } from './types';

export function RiskBadge({ level, className, prefix }: { level: RiskLevel | null | undefined; className?: string; prefix?: string }) {
    if (!level) {
        return (
            <Badge variant="outline" className={cn('text-muted-foreground font-normal', className)}>
                {prefix ? `${prefix}: ` : ''}Not assessed
            </Badge>
        );
    }

    return (
        <Badge variant="outline" className={cn(riskClasses[level], className)}>
            {prefix ? `${prefix}: ` : ''}
            {riskLabels[level]}
        </Badge>
    );
}
