import { router, usePage } from '@inertiajs/react';
import React from 'react';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

interface AccountingPeriodFilterProps {
    currentPeriod?: string;
}

export function AccountingPeriodFilter({
    currentPeriod = 'all',
}: AccountingPeriodFilterProps) {
    const { url } = usePage();

    const handlePeriodChange = (value: string) => {
        router.get(
            url.split('?')[0],
            { period: value },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    return (
        <div className="flex items-center space-x-2">
            <span className="text-sm text-muted-foreground">Period:</span>
            <Select value={currentPeriod} onValueChange={handlePeriodChange}>
                <SelectTrigger className="w-[180px]">
                    <SelectValue placeholder="Select period" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="all">All Time</SelectItem>
                    <SelectItem value="today">Today</SelectItem>
                    <SelectItem value="this_week">This Week</SelectItem>
                    <SelectItem value="this_month">This Month</SelectItem>
                    <SelectItem value="last_month">Last Month</SelectItem>
                    <SelectItem value="this_year">This Year (YTD)</SelectItem>
                    <SelectItem value="last_year">Last Year</SelectItem>
                </SelectContent>
            </Select>
        </div>
    );
}
