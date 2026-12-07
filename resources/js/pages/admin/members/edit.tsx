import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import AdminLayout from '@/layouts/AdminLayout';
import { show, update } from '@/routes/admin/members';

type MemberProfile = {
    date_of_birth: string | null;
    gender: string | null;
    residential_address: string | null;
    department: string | null;
    position: string | null;
    cadre: string | null;
    level: string | null;
    grade: string | null;
    identification_type: string | null;
    identification_number: string | null;
    next_of_kin_name: string | null;
    next_of_kin_phone: string | null;
};

type Member = {
    id: string;
    first_name: string;
    middle_name: string | null;
    last_name: string;
    email: string;
    ippis_no: string | null;
    phone: string | null;
    profile: MemberProfile | null;
};

type MemberFormData = {
    first_name: string;
    middle_name: string;
    last_name: string;
    email: string;
    ippis_no: string;
    phone: string;
    date_of_birth: string;
    gender: string;
    residential_address: string;
    department: string;
    position: string;
    cadre: string;
    level: string;
    grade: string;
    identification_type: string;
    identification_number: string;
    next_of_kin_name: string;
    next_of_kin_phone: string;
};

interface Props {
    member: Member;
}

const fields: {
    name: Exclude<keyof MemberFormData, 'residential_address'>;
    label: string;
    type?: string;
}[] = [
    { name: 'first_name', label: 'First name' },
    { name: 'middle_name', label: 'Middle name' },
    { name: 'last_name', label: 'Last name' },
    { name: 'email', label: 'Email address', type: 'email' },
    { name: 'ippis_no', label: 'IPPIS number' },
    { name: 'phone', label: 'Phone number', type: 'tel' },
    { name: 'date_of_birth', label: 'Date of birth', type: 'date' },
    { name: 'gender', label: 'Gender' },
    { name: 'department', label: 'Department' },
    { name: 'position', label: 'Position' },
    { name: 'cadre', label: 'Cadre' },
    { name: 'level', label: 'Level' },
    { name: 'grade', label: 'Grade' },
    { name: 'identification_type', label: 'Identification type' },
    { name: 'identification_number', label: 'Identification number' },
    { name: 'next_of_kin_name', label: 'Next of kin name' },
    { name: 'next_of_kin_phone', label: 'Next of kin phone', type: 'tel' },
];

export default function EditMember({ member }: Props) {
    const form = useForm<MemberFormData>({
        first_name: member.first_name,
        middle_name: member.middle_name ?? '',
        last_name: member.last_name,
        email: member.email,
        ippis_no: member.ippis_no ?? '',
        phone: member.phone ?? '',
        date_of_birth: member.profile?.date_of_birth ?? '',
        gender: member.profile?.gender ?? '',
        residential_address: member.profile?.residential_address ?? '',
        department: member.profile?.department ?? '',
        position: member.profile?.position ?? '',
        cadre: member.profile?.cadre ?? '',
        level: member.profile?.level ?? '',
        grade: member.profile?.grade ?? '',
        identification_type: member.profile?.identification_type ?? '',
        identification_number: member.profile?.identification_number ?? '',
        next_of_kin_name: member.profile?.next_of_kin_name ?? '',
        next_of_kin_phone: member.profile?.next_of_kin_phone ?? '',
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.put(update.url(member.id), { preserveScroll: true });
    }

    return (
        <>
            <Head title={`Edit ${member.first_name} ${member.last_name}`} />
            <div className="mx-auto w-full max-w-5xl space-y-6">
                <header className="flex flex-col gap-4 border-b border-border pb-5 sm:flex-row sm:items-end sm:justify-between">
                    <div className="space-y-2">
                        <p className="text-xs font-semibold tracking-[0.16em] text-primary uppercase">
                            Member management
                        </p>
                        <h1 className="text-2xl font-bold tracking-tight text-foreground sm:text-3xl">
                            Edit member details
                        </h1>
                        <p className="text-sm leading-relaxed text-muted-foreground">
                            Update contact, identification, employment, and
                            next-of-kin information for {member.first_name}{' '}
                            {member.last_name}.
                        </p>
                    </div>
                    <Button asChild variant="outline">
                        <Link href={show.url(member.id)}>Back to member</Link>
                    </Button>
                </header>

                <form onSubmit={submit} className="space-y-6">
                    <Card className="border-border bg-card">
                        <CardHeader>
                            <CardTitle className="text-lg font-semibold">
                                Account and contact
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="grid gap-5 sm:grid-cols-2">
                            {fields.slice(0, 6).map((field) => (
                                <div key={field.name} className="space-y-2">
                                    <Label htmlFor={field.name}>
                                        {field.label}
                                        {[
                                            'first_name',
                                            'last_name',
                                            'email',
                                        ].includes(field.name) && (
                                            <span aria-hidden="true"> *</span>
                                        )}
                                    </Label>
                                    <Input
                                        id={field.name}
                                        type={field.type ?? 'text'}
                                        required={[
                                            'first_name',
                                            'last_name',
                                            'email',
                                        ].includes(field.name)}
                                        value={form.data[field.name]}
                                        aria-invalid={Boolean(
                                            form.errors[field.name],
                                        )}
                                        onChange={(event) =>
                                            form.setData(
                                                field.name,
                                                event.target.value,
                                            )
                                        }
                                    />
                                    <InputError
                                        message={form.errors[field.name]}
                                    />
                                </div>
                            ))}
                        </CardContent>
                    </Card>

                    <Card className="border-border bg-card">
                        <CardHeader>
                            <CardTitle className="text-lg font-semibold">
                                Personal and employment details
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="grid gap-5 sm:grid-cols-2">
                            {fields.slice(6).map((field) => (
                                <div key={field.name} className="space-y-2">
                                    <Label htmlFor={field.name}>
                                        {field.label}
                                    </Label>
                                    <Input
                                        id={field.name}
                                        type={field.type ?? 'text'}
                                        value={form.data[field.name]}
                                        aria-invalid={Boolean(
                                            form.errors[field.name],
                                        )}
                                        onChange={(event) =>
                                            form.setData(
                                                field.name,
                                                event.target.value,
                                            )
                                        }
                                    />
                                    <InputError
                                        message={form.errors[field.name]}
                                    />
                                </div>
                            ))}
                            <div className="space-y-2 sm:col-span-2">
                                <Label htmlFor="residential_address">
                                    Residential address
                                </Label>
                                <Textarea
                                    id="residential_address"
                                    value={form.data.residential_address}
                                    aria-invalid={Boolean(
                                        form.errors.residential_address,
                                    )}
                                    onChange={(event) =>
                                        form.setData(
                                            'residential_address',
                                            event.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    message={form.errors.residential_address}
                                />
                            </div>
                        </CardContent>
                    </Card>

                    <div className="flex flex-col-reverse justify-end gap-3 sm:flex-row">
                        <Button asChild variant="outline">
                            <Link href={show.url(member.id)}>Cancel</Link>
                        </Button>
                        <Button
                            type="submit"
                            size="lg"
                            disabled={form.processing}
                        >
                            {form.processing
                                ? 'Saving changes…'
                                : 'Save changes'}
                        </Button>
                    </div>
                </form>
            </div>
        </>
    );
}

EditMember.layout = (page: ReactNode) => (
    <AdminLayout title="Edit member">{page}</AdminLayout>
);
