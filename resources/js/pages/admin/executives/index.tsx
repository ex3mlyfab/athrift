import { Head, router } from '@inertiajs/react';
import { Award, Clock, Plus, UserCheck, Users } from 'lucide-react';
import React, { useMemo, useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import AdminLayout from '@/layouts/AdminLayout';

interface MemberOption {
    id: string;
    name: string;
    email: string;
}

interface ExecutiveRecord {
    id: string;
    post: string;
    term_start_date: string;
    term_end_date: string | null;
    status: 'active' | 'finished';
    notes: string | null;
    user: {
        id: string;
        first_name: string;
        last_name: string;
        email: string;
    };
}

interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
    links: { url: string | null; label: string; active: boolean }[];
}

interface Props {
    executives: Paginated<ExecutiveRecord>;
    members: MemberOption[];
    posts: string[];
    filters: { search?: string; status?: string; post?: string };
    summary: { active: number; current: number; finished: number };
}

const POST_SUGGESTIONS = [
    'President',
    'Vice President',
    'Secretary',
    'Financial Secretary',
    'Treasurer',
    'Public Relations Officer',
    'Auditor',
    'Organising Secretary',
    'Trustee',
];

function toDateInput(value: string | null): string {
    return value ? value.slice(0, 10) : '';
}

function formatDate(value: string | null): string {
    if (!value) {
        return 'Open-ended';
    }

    return new Date(value).toLocaleDateString('en-NG', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
}

function memberName(record: ExecutiveRecord): string {
    return `${record.user.first_name} ${record.user.last_name}`.trim();
}

export default function ExecutivesIndex({
    executives,
    members,
    posts,
    filters,
    summary,
}: Props) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [dialogOpen, setDialogOpen] = useState(false);
    const [editing, setEditing] = useState<ExecutiveRecord | null>(null);
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [form, setForm] = useState({
        user_id: '',
        post: '',
        term_start_date: '',
        term_end_date: '',
        notes: '',
    });

    const postOptions = useMemo(
        () => Array.from(new Set([...POST_SUGGESTIONS, ...posts])),
        [posts],
    );

    const applyFilters = (next: {
        search?: string;
        status?: string;
        post?: string;
    }) => {
        router.get(
            '/admin/executives',
            { ...filters, ...next, page: 1 },
            { preserveState: true, preserveScroll: true },
        );
    };

    const openCreate = () => {
        setEditing(null);
        setErrors({});
        setForm({
            user_id: '',
            post: '',
            term_start_date: '',
            term_end_date: '',
            notes: '',
        });
        setDialogOpen(true);
    };

    const openEdit = (record: ExecutiveRecord) => {
        setEditing(record);
        setErrors({});
        setForm({
            user_id: record.user.id,
            post: record.post,
            term_start_date: toDateInput(record.term_start_date),
            term_end_date: toDateInput(record.term_end_date),
            notes: record.notes ?? '',
        });
        setDialogOpen(true);
    };

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        setProcessing(true);
        setErrors({});

        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setDialogOpen(false);
                setProcessing(false);
            },
            onError: (validationErrors: Record<string, string>) => {
                setErrors(validationErrors);
                setProcessing(false);
            },
        };

        if (editing) {
            router.patch(`/admin/executives/${editing.id}`, form, options);
        } else {
            router.post('/admin/executives', form, options);
        }
    };

    const endTerm = (record: ExecutiveRecord) => {
        if (
            confirm(
                `End ${memberName(record)}'s term as ${record.post}? The record stays in history as finished.`,
            )
        ) {
            router.post(
                `/admin/executives/${record.id}/end-term`,
                {},
                { preserveScroll: true },
            );
        }
    };

    return (
        <>
            <Head title="Executives" />

            <div className="space-y-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 className="text-xl font-bold tracking-tight">
                            Executive Registry
                        </h2>
                        <p className="text-sm text-gray-500">
                            Posts, tenure and term status. Current executives use
                            the executive loan rate.
                        </p>
                    </div>
                    <Button onClick={openCreate}>
                        <Plus className="mr-2 h-4 w-4" /> Record executive
                    </Button>
                </div>

                <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between pb-2">
                            <CardTitle className="text-sm font-medium text-gray-500">
                                Current executives
                            </CardTitle>
                            <UserCheck className="h-4 w-4 text-emerald-600" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">
                                {summary.current}
                            </div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between pb-2">
                            <CardTitle className="text-sm font-medium text-gray-500">
                                Active terms
                            </CardTitle>
                            <Award className="h-4 w-4 text-blue-600" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">
                                {summary.active}
                            </div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between pb-2">
                            <CardTitle className="text-sm font-medium text-gray-500">
                                Finished terms
                            </CardTitle>
                            <Clock className="h-4 w-4 text-gray-500" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">
                                {summary.finished}
                            </div>
                        </CardContent>
                    </Card>
                </div>

                <div className="rounded-xl border border-gray-200 bg-white p-4">
                    <div className="flex flex-wrap items-end gap-3">
                        <div className="min-w-56 flex-1">
                            <Label htmlFor="executive-search">Search</Label>
                            <form
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    applyFilters({ search });
                                }}
                            >
                                <Input
                                    id="executive-search"
                                    placeholder="Member name or email"
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                />
                            </form>
                        </div>
                        <div>
                            <Label>Status</Label>
                            <Select
                                value={filters.status ?? 'all'}
                                onValueChange={(value) =>
                                    applyFilters({
                                        status:
                                            value === 'all' ? undefined : value,
                                    })
                                }
                            >
                                <SelectTrigger className="w-40">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">
                                        All statuses
                                    </SelectItem>
                                    <SelectItem value="active">
                                        Active
                                    </SelectItem>
                                    <SelectItem value="finished">
                                        Finished
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                        <div>
                            <Label>Post</Label>
                            <Select
                                value={filters.post ?? 'all'}
                                onValueChange={(value) =>
                                    applyFilters({
                                        post:
                                            value === 'all' ? undefined : value,
                                    })
                                }
                            >
                                <SelectTrigger className="w-52">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">All posts</SelectItem>
                                    {postOptions.map((post) => (
                                        <SelectItem key={post} value={post}>
                                            {post}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                    </div>
                </div>

                <div className="overflow-hidden rounded-xl border border-gray-200 bg-white">
                    <table className="w-full text-left text-sm">
                        <thead className="border-b bg-gray-50 text-xs font-semibold text-gray-600 uppercase">
                            <tr>
                                <th className="px-4 py-3">Member</th>
                                <th className="px-4 py-3">Post</th>
                                <th className="px-4 py-3">Term</th>
                                <th className="px-4 py-3">Status</th>
                                <th className="px-4 py-3 text-right">
                                    Actions
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {executives.data.length === 0 ? (
                                <tr>
                                    <td
                                        colSpan={5}
                                        className="px-4 py-10 text-center text-gray-500"
                                    >
                                        <Users className="mx-auto mb-2 h-8 w-8 text-gray-300" />
                                        No executive records yet.
                                    </td>
                                </tr>
                            ) : (
                                executives.data.map((record) => (
                                    <tr
                                        key={record.id}
                                        className="border-b last:border-0"
                                    >
                                        <td className="px-4 py-3">
                                            <div className="font-medium text-gray-900">
                                                {memberName(record)}
                                            </div>
                                            <div className="text-xs text-gray-500">
                                                {record.user.email}
                                            </div>
                                        </td>
                                        <td className="px-4 py-3">
                                            {record.post}
                                        </td>
                                        <td className="px-4 py-3 text-gray-600">
                                            {formatDate(
                                                record.term_start_date,
                                            )}{' '}
                                            →{' '}
                                            {formatDate(record.term_end_date)}
                                        </td>
                                        <td className="px-4 py-3">
                                            <span
                                                className={`rounded px-2 py-1 text-xs font-medium uppercase ${
                                                    record.status === 'active'
                                                        ? 'bg-emerald-100 text-emerald-800'
                                                        : 'bg-gray-100 text-gray-700'
                                                }`}
                                            >
                                                {record.status}
                                            </span>
                                        </td>
                                        <td className="px-4 py-3">
                                            <div className="flex justify-end gap-2">
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() =>
                                                        openEdit(record)
                                                    }
                                                >
                                                    Edit
                                                </Button>
                                                {record.status ===
                                                    'active' && (
                                                    <Button
                                                        size="sm"
                                                        variant="destructive"
                                                        onClick={() =>
                                                            endTerm(record)
                                                        }
                                                    >
                                                        End term
                                                    </Button>
                                                )}
                                            </div>
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>

                <div className="flex flex-wrap items-center justify-between gap-2">
                    <p className="text-sm text-gray-500">
                        Showing {executives.from ?? 0}–{executives.to ?? 0} of{' '}
                        {executives.total}
                    </p>
                    <div className="flex flex-wrap gap-1">
                        {executives.links.map((link, index) => (
                            <button
                                key={`${link.label}-${index}`}
                                type="button"
                                disabled={!link.url || link.active}
                                onClick={() => {
                                    if (link.url) {
                                        router.get(link.url);
                                    }
                                }}
                                className={`rounded border px-3 py-1 text-xs ${
                                    link.active
                                        ? 'border-emerald-600 bg-emerald-600 text-white'
                                        : 'border-gray-300 bg-white text-gray-700 disabled:opacity-40'
                                }`}
                                dangerouslySetInnerHTML={{
                                    __html: link.label,
                                }}
                            />
                        ))}
                    </div>
                </div>
            </div>

            <Dialog open={dialogOpen} onOpenChange={setDialogOpen}>
                <DialogContent className="max-h-[90vh] overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle>
                            {editing
                                ? 'Edit executive record'
                                : 'Record executive'}
                        </DialogTitle>
                        <DialogDescription>
                            A member can hold only one active post at a time.
                            Terms ending in the past are saved as finished.
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submit} className="space-y-4">
                        {errors.error && (
                            <p className="rounded bg-red-50 p-3 text-sm text-red-700">
                                {errors.error}
                            </p>
                        )}
                        <div className="space-y-2">
                            <Label htmlFor="executive-member">Member</Label>
                            <Select
                                value={form.user_id}
                                onValueChange={(value) =>
                                    setForm({ ...form, user_id: value })
                                }
                                disabled={editing !== null}
                            >
                                <SelectTrigger id="executive-member">
                                    <SelectValue placeholder="Select a member" />
                                </SelectTrigger>
                                <SelectContent>
                                    {members.map((member) => (
                                        <SelectItem
                                            key={member.id}
                                            value={member.id}
                                        >
                                            {member.name} — {member.email}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={errors.user_id} />
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="executive-post">Post</Label>
                            <Input
                                id="executive-post"
                                list="executive-posts"
                                value={form.post}
                                onChange={(event) =>
                                    setForm({
                                        ...form,
                                        post: event.target.value,
                                    })
                                }
                                placeholder="e.g. Treasurer"
                            />
                            <datalist id="executive-posts">
                                {postOptions.map((post) => (
                                    <option key={post} value={post} />
                                ))}
                            </datalist>
                            <InputError message={errors.post} />
                        </div>

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div className="space-y-2">
                                <Label htmlFor="term-start">Term start</Label>
                                <Input
                                    id="term-start"
                                    type="date"
                                    value={form.term_start_date}
                                    onChange={(event) =>
                                        setForm({
                                            ...form,
                                            term_start_date: event.target.value,
                                        })
                                    }
                                />
                                <InputError
                                    message={errors.term_start_date}
                                />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="term-end">
                                    Term end (optional)
                                </Label>
                                <Input
                                    id="term-end"
                                    type="date"
                                    value={form.term_end_date}
                                    onChange={(event) =>
                                        setForm({
                                            ...form,
                                            term_end_date: event.target.value,
                                        })
                                    }
                                />
                                <InputError message={errors.term_end_date} />
                            </div>
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="executive-notes">Notes</Label>
                            <Textarea
                                id="executive-notes"
                                rows={2}
                                value={form.notes}
                                onChange={(event) =>
                                    setForm({
                                        ...form,
                                        notes: event.target.value,
                                    })
                                }
                            />
                            <InputError message={errors.notes} />
                        </div>

                        <DialogFooter className="gap-2">
                            <DialogClose asChild>
                                <Button type="button" variant="outline">
                                    Cancel
                                </Button>
                            </DialogClose>
                            <Button type="submit" disabled={processing}>
                                {editing ? 'Save changes' : 'Record executive'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}

ExecutivesIndex.layout = (page: any) => (
    <AdminLayout title="Executives">{page}</AdminLayout>
);