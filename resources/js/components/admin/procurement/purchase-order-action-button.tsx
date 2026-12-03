import { useForm } from '@inertiajs/react';
import { AlertTriangle } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';

export function PurchaseOrderActionButton({
    url,
    label,
    confirmLabel,
    description,
    reasonRequired = false,
    variant = 'outline',
    icon: Icon,
    disabled = false,
}: {
    url: string;
    label: string;
    confirmLabel: string;
    description: string;
    reasonRequired?: boolean;
    variant?: 'default' | 'outline' | 'destructive';
    icon: LucideIcon;
    disabled?: boolean;
}) {
    const [open, setOpen] = useState(false);
    const form = useForm({ reason: '' });
    const errorMessage = (form.errors as Record<string, string | undefined>)
        .error;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(url, {
            preserveScroll: true,
            onSuccess: () => setOpen(false),
        });
    };

    return (
        <Dialog
            open={open}
            onOpenChange={(nextOpen) => {
                setOpen(nextOpen);

                if (nextOpen) {
                    form.reset('reason');
                    form.clearErrors();
                }
            }}
        >
            <DialogTrigger asChild>
                <Button
                    type="button"
                    variant={variant}
                    disabled={disabled || form.processing}
                >
                    <Icon className="size-4" /> {label}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{label}</DialogTitle>
                    <DialogDescription>{description}</DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="space-y-4">
                    {errorMessage && (
                        <Alert variant="destructive">
                            <AlertTriangle />
                            <AlertTitle>Action not completed</AlertTitle>
                            <AlertDescription>{errorMessage}</AlertDescription>
                        </Alert>
                    )}
                    {reasonRequired && (
                        <div className="space-y-2">
                            <Label htmlFor="po-decision-reason">Reason *</Label>
                            <Textarea
                                id="po-decision-reason"
                                value={form.data.reason}
                                onChange={(event) =>
                                    form.setData('reason', event.target.value)
                                }
                                maxLength={2000}
                                rows={4}
                                placeholder="Record a clear reason for the audit trail…"
                                required
                            />
                            <InputError message={form.errors.reason} />
                        </div>
                    )}
                    <DialogFooter>
                        <DialogClose asChild>
                            <Button type="button" variant="outline">
                                Cancel
                            </Button>
                        </DialogClose>
                        <Button
                            type="submit"
                            variant={
                                variant === 'destructive'
                                    ? 'destructive'
                                    : 'default'
                            }
                            disabled={form.processing}
                        >
                            {form.processing ? 'Working…' : confirmLabel}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
