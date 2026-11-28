import { Head, useForm } from '@inertiajs/react';
import type { FormEventHandler } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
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

interface GuarantorFields {
    name: string;
    department: string;
    position: string;
    telephone: string;
}

export default function KycEdit({ profile }: { profile: any }) {
    const initialGuarantors: GuarantorFields[] =
        profile?.guarantors?.length > 0
            ? profile.guarantors
            : [
                  { name: '', department: '', position: '', telephone: '' },
                  { name: '', department: '', position: '', telephone: '' },
                  { name: '', department: '', position: '', telephone: '' },
              ];

    const { data, setData, post, processing, errors } = useForm({
        date_of_birth: profile?.date_of_birth || '',
        gender: profile?.gender || '',
        residential_address: profile?.residential_address || '',
        identification_type: profile?.identification_type || '',
        identification_number: profile?.identification_number || '',
        identification_document: null as File | null,
        next_of_kin_name: profile?.next_of_kin_name || '',
        next_of_kin_phone: profile?.next_of_kin_phone || '',
        department: profile?.department || '',
        position: profile?.position || '',
        cadre: profile?.cadre || '',
        level: profile?.level || '',
        grade: profile?.grade || '',
        guarantors: initialGuarantors,
        guarantors_document: null as File | null,
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post('/portal/kyc', {
            forceFormData: true,
            preserveScroll: true,
        });
    };

    return (
        <>
            <Head title="Complete KYC" />

            <div className="flex h-full flex-1 flex-col gap-6 overflow-x-auto p-4 md:p-8">
                <div className="mb-2">
                    <h1 className="text-2xl font-bold tracking-tight text-foreground md:text-3xl">
                        Complete Your KYC Profile
                    </h1>
                    <p className="mt-2 text-muted-foreground">
                        Please provide your personal details to verify your
                        identity and activate your account.
                    </p>
                </div>

                <div className="rounded-2xl border border-border bg-card p-6 shadow-sm md:p-8 dark:bg-card/50">
                    <form onSubmit={submit} className="space-y-10">
                        {/* Section: Personal Info */}
                        <div>
                            <h3 className="mb-6 border-b border-border pb-3 text-lg font-semibold tracking-tight text-foreground">
                                Personal Information
                            </h3>
                            <div className="grid grid-cols-1 gap-6 md:grid-cols-2">
                                <div className="space-y-2">
                                    <Label htmlFor="date_of_birth">
                                        Date of Birth
                                    </Label>
                                    <Input
                                        id="date_of_birth"
                                        type="date"
                                        value={data.date_of_birth}
                                        onChange={(e) =>
                                            setData(
                                                'date_of_birth',
                                                e.target.value,
                                            )
                                        }
                                    />
                                    <InputError
                                        message={errors.date_of_birth}
                                    />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="gender">Gender</Label>
                                    <Select
                                        value={data.gender}
                                        onValueChange={(v) =>
                                            setData('gender', v)
                                        }
                                    >
                                        <SelectTrigger id="gender">
                                            <SelectValue placeholder="Select Gender" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="male">
                                                Male
                                            </SelectItem>
                                            <SelectItem value="female">
                                                Female
                                            </SelectItem>
                                            <SelectItem value="other">
                                                Other
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors.gender} />
                                </div>
                                <div className="space-y-2 md:col-span-2">
                                    <Label htmlFor="residential_address">
                                        Residential Address
                                    </Label>
                                    <Textarea
                                        id="residential_address"
                                        rows={3}
                                        className="resize-none"
                                        value={data.residential_address}
                                        onChange={(e) =>
                                            setData(
                                                'residential_address',
                                                e.target.value,
                                            )
                                        }
                                        placeholder="Enter your full residential address"
                                    />
                                    <InputError
                                        message={errors.residential_address}
                                    />
                                </div>
                            </div>
                        </div>

                        {/* Section: Identification */}
                        <div>
                            <h3 className="mb-6 border-b border-border pb-3 text-lg font-semibold tracking-tight text-foreground">
                                Identification
                            </h3>
                            <div className="grid grid-cols-1 gap-6 md:grid-cols-2">
                                <div className="space-y-2">
                                    <Label htmlFor="identification_type">
                                        ID Type
                                    </Label>
                                    <Select
                                        value={data.identification_type}
                                        onValueChange={(v) =>
                                            setData('identification_type', v)
                                        }
                                    >
                                        <SelectTrigger id="identification_type">
                                            <SelectValue placeholder="Select ID Type" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="nin">
                                                National ID (NIN)
                                            </SelectItem>
                                            <SelectItem value="passport">
                                                International Passport
                                            </SelectItem>
                                            <SelectItem value="drivers_license">
                                                Driver's License
                                            </SelectItem>
                                            <SelectItem value="voters_card">
                                                Voter's Card
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                    <InputError
                                        message={errors.identification_type}
                                    />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="identification_number">
                                        ID Number
                                    </Label>
                                    <Input
                                        id="identification_number"
                                        type="text"
                                        value={data.identification_number}
                                        onChange={(e) =>
                                            setData(
                                                'identification_number',
                                                e.target.value,
                                            )
                                        }
                                        placeholder="Enter your ID number"
                                    />
                                    <InputError
                                        message={errors.identification_number}
                                    />
                                </div>
                                <div className="space-y-2 md:col-span-2">
                                    <Label htmlFor="identification_document">
                                        Upload ID Document (Image or PDF)
                                    </Label>
                                    <Input
                                        id="identification_document"
                                        type="file"
                                        accept=".jpg,.jpeg,.png,.pdf"
                                        className="cursor-pointer border-border/80 file:-mt-2 file:mr-4 file:-ml-3 file:cursor-pointer file:rounded-l-md file:bg-primary/10 file:px-4 file:py-2 file:font-medium file:text-primary hover:file:bg-primary/20"
                                        onChange={(e) =>
                                            setData(
                                                'identification_document',
                                                e.target.files?.[0] || null,
                                            )
                                        }
                                    />
                                    <InputError
                                        message={errors.identification_document}
                                    />
                                </div>
                            </div>
                        </div>

                        {/* Section: Next of Kin */}
                        <div>
                            <h3 className="mb-6 border-b border-border pb-3 text-lg font-semibold tracking-tight text-foreground">
                                Next of Kin
                            </h3>
                            <div className="grid grid-cols-1 gap-6 md:grid-cols-2">
                                <div className="space-y-2">
                                    <Label htmlFor="next_of_kin_name">
                                        Full Name
                                    </Label>
                                    <Input
                                        id="next_of_kin_name"
                                        type="text"
                                        value={data.next_of_kin_name}
                                        onChange={(e) =>
                                            setData(
                                                'next_of_kin_name',
                                                e.target.value,
                                            )
                                        }
                                        placeholder="Next of kin's full name"
                                    />
                                    <InputError
                                        message={errors.next_of_kin_name}
                                    />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="next_of_kin_phone">
                                        Phone Number
                                    </Label>
                                    <Input
                                        id="next_of_kin_phone"
                                        type="tel"
                                        value={data.next_of_kin_phone}
                                        onChange={(e) =>
                                            setData(
                                                'next_of_kin_phone',
                                                e.target.value,
                                            )
                                        }
                                        placeholder="e.g. 08012345678"
                                    />
                                    <InputError
                                        message={errors.next_of_kin_phone}
                                    />
                                </div>
                            </div>
                        </div>

                        {/* Section: Employment Details */}
                        <div>
                            <h3 className="mb-6 border-b border-border pb-3 text-lg font-semibold tracking-tight text-foreground">
                                Employment Details
                            </h3>
                            <div className="grid grid-cols-1 gap-6 md:grid-cols-2">
                                <div className="space-y-2">
                                    <Label htmlFor="department">
                                        Department
                                    </Label>
                                    <Input
                                        id="department"
                                        type="text"
                                        value={data.department}
                                        onChange={(e) =>
                                            setData(
                                                'department',
                                                e.target.value,
                                            )
                                        }
                                        placeholder="Your department"
                                    />
                                    <InputError message={errors.department} />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="position">Position</Label>
                                    <Input
                                        id="position"
                                        type="text"
                                        value={data.position}
                                        onChange={(e) =>
                                            setData('position', e.target.value)
                                        }
                                        placeholder="Your position"
                                    />
                                    <InputError message={errors.position} />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="cadre">Cadre</Label>
                                    <Input
                                        id="cadre"
                                        type="text"
                                        value={data.cadre}
                                        onChange={(e) =>
                                            setData('cadre', e.target.value)
                                        }
                                        placeholder="Your cadre"
                                    />
                                    <InputError message={errors.cadre} />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="level">Level</Label>
                                    <Input
                                        id="level"
                                        type="text"
                                        value={data.level}
                                        onChange={(e) =>
                                            setData('level', e.target.value)
                                        }
                                        placeholder="Your level"
                                    />
                                    <InputError message={errors.level} />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="grade">Grade</Label>
                                    <Input
                                        id="grade"
                                        type="text"
                                        value={data.grade}
                                        onChange={(e) =>
                                            setData('grade', e.target.value)
                                        }
                                        placeholder="Your grade"
                                    />
                                    <InputError message={errors.grade} />
                                </div>
                            </div>
                        </div>

                        {/* Section: Guarantors */}
                        <div>
                            <div className="mb-6 flex items-end justify-between border-b border-border pb-3">
                                <h3 className="text-lg font-semibold tracking-tight text-foreground">
                                    Guarantors (3 Required)
                                </h3>
                                <a
                                    href="/portal/kyc/guarantors/print"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="text-sm font-medium text-primary hover:underline"
                                >
                                    Print Guarantors Form
                                </a>
                            </div>

                            <div className="space-y-8">
                                {data.guarantors.map((guarantor, index) => (
                                    <div
                                        key={index}
                                        className="rounded-xl border border-border/60 bg-muted/20 p-4"
                                    >
                                        <h4 className="mb-4 font-medium">
                                            Guarantor {index + 1}
                                        </h4>
                                        <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                                            <div className="space-y-2">
                                                <Label>Full Name</Label>
                                                <Input
                                                    type="text"
                                                    value={guarantor.name}
                                                    onChange={(e) => {
                                                        const newGuarantors = [
                                                            ...data.guarantors,
                                                        ];
                                                        newGuarantors[
                                                            index
                                                        ].name = e.target.value;
                                                        setData(
                                                            'guarantors',
                                                            newGuarantors,
                                                        );
                                                    }}
                                                />
                                                <InputError
                                                    message={
                                                        (errors as any)[
                                                            `guarantors.${index}.name`
                                                        ]
                                                    }
                                                />
                                            </div>
                                            <div className="space-y-2">
                                                <Label>Department</Label>
                                                <Input
                                                    type="text"
                                                    value={guarantor.department}
                                                    onChange={(e) => {
                                                        const newGuarantors = [
                                                            ...data.guarantors,
                                                        ];
                                                        newGuarantors[
                                                            index
                                                        ].department =
                                                            e.target.value;
                                                        setData(
                                                            'guarantors',
                                                            newGuarantors,
                                                        );
                                                    }}
                                                />
                                                <InputError
                                                    message={
                                                        (errors as any)[
                                                            `guarantors.${index}.department`
                                                        ]
                                                    }
                                                />
                                            </div>
                                            <div className="space-y-2">
                                                <Label>Position</Label>
                                                <Input
                                                    type="text"
                                                    value={guarantor.position}
                                                    onChange={(e) => {
                                                        const newGuarantors = [
                                                            ...data.guarantors,
                                                        ];
                                                        newGuarantors[
                                                            index
                                                        ].position =
                                                            e.target.value;
                                                        setData(
                                                            'guarantors',
                                                            newGuarantors,
                                                        );
                                                    }}
                                                />
                                                <InputError
                                                    message={
                                                        (errors as any)[
                                                            `guarantors.${index}.position`
                                                        ]
                                                    }
                                                />
                                            </div>
                                            <div className="space-y-2">
                                                <Label>Telephone</Label>
                                                <Input
                                                    type="tel"
                                                    value={guarantor.telephone}
                                                    onChange={(e) => {
                                                        const newGuarantors = [
                                                            ...data.guarantors,
                                                        ];
                                                        newGuarantors[
                                                            index
                                                        ].telephone =
                                                            e.target.value;
                                                        setData(
                                                            'guarantors',
                                                            newGuarantors,
                                                        );
                                                    }}
                                                />
                                                <InputError
                                                    message={
                                                        (errors as any)[
                                                            `guarantors.${index}.telephone`
                                                        ]
                                                    }
                                                />
                                            </div>
                                        </div>
                                    </div>
                                ))}
                            </div>

                            <div className="mt-6 border-t border-border pt-6">
                                <div className="space-y-2">
                                    <Label htmlFor="guarantors_document">
                                        Upload Signed Guarantors Document (Image
                                        or PDF)
                                    </Label>
                                    <Input
                                        id="guarantors_document"
                                        type="file"
                                        accept=".jpg,.jpeg,.png,.pdf"
                                        className="cursor-pointer border-border/80 file:-mt-2 file:mr-4 file:-ml-3 file:cursor-pointer file:rounded-l-md file:bg-primary/10 file:px-4 file:py-2 file:font-medium file:text-primary hover:file:bg-primary/20"
                                        onChange={(e) =>
                                            setData(
                                                'guarantors_document',
                                                e.target.files?.[0] || null,
                                            )
                                        }
                                    />
                                    <p className="text-xs text-muted-foreground">
                                        Print the form, have the 3 guarantors
                                        sign it, and upload the scanned document
                                        here.
                                    </p>
                                    <InputError
                                        message={errors.guarantors_document}
                                    />
                                </div>
                            </div>
                        </div>

                        <div className="flex justify-end pt-4">
                            <Button
                                type="submit"
                                disabled={processing}
                                className="w-full px-8 md:w-auto"
                                size="lg"
                            >
                                Submit KYC Documents
                            </Button>
                        </div>
                    </form>
                </div>
            </div>
        </>
    );
}

KycEdit.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: '/portal/dashboard' },
        { title: 'Complete KYC', href: '/portal/kyc' },
    ],
};
