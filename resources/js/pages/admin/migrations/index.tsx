import { Head, Link, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    CircleCheck,
    Database,
    Download,
    FileSpreadsheet,
    HandCoins,
    UsersRound,
    WalletCards,
} from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AdminLayout from '@/layouts/AdminLayout';
import { index as migrationOverview } from '@/routes/admin/migrations';
import {
    importMethod as importLoanRepayments,
    index as loanImportPage,
    template as loanTemplate,
} from '@/routes/admin/migrations/loans';
import {
    importMethod as importMemberDetails,
    index as memberImportPage,
    template as memberTemplate,
} from '@/routes/admin/migrations/members';
import {
    importMethod as importSavingsBalances,
    index as savingsImportPage,
    template as savingsTemplate,
} from '@/routes/admin/migrations/savings';

type ImportKind = 'overview' | 'members' | 'savings' | 'loans';
type PermissionKey = Exclude<ImportKind, 'overview'>;

interface Props {
    activeImport: ImportKind;
    can: Record<PermissionKey, boolean>;
    loanProducts: { id: string; name: string; interest_rate: string }[];
}

interface ImportCardProps {
    title: string;
    description: string;
    templateUrl: string;
    file: File | null;
    processing: boolean;
    progress?: { percentage?: number } | null;
    error?: string;
    wasSuccessful: boolean;
    onFileChange: (file: File | null) => void;
    onSubmit: (event: FormEvent<HTMLFormElement>) => void;
    children?: ReactNode;
}

const modules = [
    {
        key: 'members',
        title: 'Member details',
        description:
            'Create member accounts or update matching members with contact, employment, and profile information.',
        icon: UsersRound,
        href: memberImportPage.url(),
        templateUrl: memberTemplate.url(),
    },
    {
        key: 'savings',
        title: 'Savings starting balances',
        description:
            'Bring opening savings balances into member accounts and post each credit through the savings ledger.',
        icon: WalletCards,
        href: savingsImportPage.url(),
        templateUrl: savingsTemplate.url(),
    },
    {
        key: 'loans',
        title: 'Loan repayments',
        description:
            'Set up active legacy loans using original principal, remaining months, and the monthly repayment amount.',
        icon: HandCoins,
        href: loanImportPage.url(),
        templateUrl: loanTemplate.url(),
    },
] as const;

export default function LegacyDataMigration({
    activeImport,
    can,
    loanProducts,
}: Props) {
    const memberForm = useForm({ file: null as File | null });
    const savingsForm = useForm({ file: null as File | null });
    const loanForm = useForm({ file: null as File | null });
    const selectedModule = modules.find((module) => module.key === activeImport);

    function submitMembers(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (memberForm.data.file === null) {
            return;
        }

        memberForm.post(importMemberDetails.url(), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => memberForm.reset(),
        });
    }

    function submitSavings(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (savingsForm.data.file === null) {
            return;
        }

        savingsForm.post(importSavingsBalances.url(), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => savingsForm.reset(),
        });
    }

    function submitLoans(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (loanForm.data.file === null) {
            return;
        }

        loanForm.post(importLoanRepayments.url(), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => loanForm.reset(),
        });
    }

    function renderImportCard(module: (typeof modules)[number]) {
        if (module.key === 'members') {
            return (
                <ImportCard
                    title={module.title}
                    description={module.description}
                    templateUrl={module.templateUrl}
                    file={memberForm.data.file}
                    processing={memberForm.processing}
                    progress={memberForm.progress}
                    error={memberForm.errors.file}
                    wasSuccessful={memberForm.wasSuccessful}
                    onFileChange={(file) => memberForm.setData('file', file)}
                    onSubmit={submitMembers}
                >
                    <p className="text-sm leading-relaxed text-foreground">
                        Required columns:{' '}
                        <code className="rounded bg-muted px-1.5 py-0.5 font-mono text-xs">
                            first_name, last_name, and email or ippis_no
                        </code>
                        . Blank optional cells leave existing profile details
                        unchanged. Rows with an IPPIS number but no email receive
                        a temporary platform address.
                    </p>
                </ImportCard>
            );
        }

        if (module.key === 'savings') {
            return (
                <ImportCard
                    title={module.title}
                    description={module.description}
                    templateUrl={module.templateUrl}
                    file={savingsForm.data.file}
                    processing={savingsForm.processing}
                    progress={savingsForm.progress}
                    error={savingsForm.errors.file}
                    wasSuccessful={savingsForm.wasSuccessful}
                    onFileChange={(file) => savingsForm.setData('file', file)}
                    onSubmit={submitSavings}
                >
                    <p className="text-sm leading-relaxed text-foreground">
                        Identify members by IPPIS number or email. Add a savings
                        plan when a member has multiple accounts. Re-uploading
                        the same balance is safe; a different balance for an
                        already migrated account is rejected.
                    </p>
                </ImportCard>
            );
        }

        return (
            <ImportCard
                title={module.title}
                description={module.description}
                templateUrl={module.templateUrl}
                file={loanForm.data.file}
                processing={loanForm.processing}
                progress={loanForm.progress}
                error={loanForm.errors.file}
                wasSuccessful={loanForm.wasSuccessful}
                onFileChange={(file) => loanForm.setData('file', file)}
                onSubmit={submitLoans}
            >
                <div className="space-y-3">
                    <p className="text-sm leading-relaxed text-foreground">
                        Each row creates one active cash loan. The remaining
                        balance is the monthly repayment multiplied by months
                        remaining; the importer creates the future schedule
                        and opening loan-receivable entry. Historical payments
                        are not fabricated.
                    </p>
                    <div className="rounded-lg border border-border bg-muted/50 p-4">
                        <p className="text-xs font-semibold tracking-wide text-foreground uppercase">
                            Active cash loan products
                        </p>
                        {loanProducts.length > 0 ? (
                            <ul className="mt-2 flex flex-wrap gap-2">
                                {loanProducts.map((product) => (
                                    <li
                                        key={product.id}
                                        className="rounded-md border border-border bg-card px-2.5 py-1 text-sm font-medium text-foreground"
                                    >
                                        {product.name}
                                    </li>
                                ))}
                            </ul>
                        ) : (
                            <p className="mt-2 text-sm text-destructive">
                                Add an active cash loan product before importing
                                legacy loans.
                            </p>
                        )}
                        <p className="mt-2 text-sm leading-relaxed text-muted-foreground">
                            The loan_product column must match one of these
                            names. Monthly amounts in the file determine the
                            schedule.
                        </p>
                    </div>
                </div>
            </ImportCard>
        );
    }

    return (
        <>
            <Head title="Legacy Data Migration" />
            <div className="mx-auto w-full max-w-6xl space-y-8">
                <header className="flex flex-col gap-5 border-b border-border pb-6 sm:flex-row sm:items-end sm:justify-between">
                    <div className="space-y-2">
                        <p className="inline-flex items-center gap-2 text-xs font-semibold tracking-[0.16em] text-primary uppercase">
                            <Database className="size-4" />
                            Cooperative records
                        </p>
                        <h1 className="text-balance text-2xl font-bold tracking-tight text-foreground sm:text-3xl">
                            {selectedModule?.title ?? 'Legacy data migration'}
                        </h1>
                        <p className="max-w-2xl text-sm leading-relaxed text-muted-foreground">
                            Move existing records into Athrift with validated
                            CSV templates and accounting entries that remain
                            traceable.
                        </p>
                    </div>
                    {activeImport !== 'overview' && (
                        <Button asChild variant="outline">
                            <Link href={migrationOverview.url()}>
                                <ArrowLeft aria-hidden="true" />
                                All migration types
                            </Link>
                        </Button>
                    )}
                </header>

                {activeImport === 'overview' ? (
                    <section
                        aria-label="Available migration imports"
                        className="grid gap-5 md:grid-cols-2 xl:grid-cols-3"
                    >
                        {modules
                            .filter((module) => can[module.key])
                            .map((module) => {
                                const Icon = module.icon;

                                return (
                                    <Card
                                        key={module.key}
                                        className="border-border bg-card shadow-sm"
                                    >
                                        <CardHeader>
                                            <div className="flex size-11 items-center justify-center rounded-lg bg-primary/10 text-primary">
                                                <Icon
                                                    aria-hidden="true"
                                                    className="size-5"
                                                />
                                            </div>
                                            <CardTitle className="pt-2 text-lg font-semibold">
                                                {module.title}
                                            </CardTitle>
                                        </CardHeader>
                                        <CardContent className="space-y-5">
                                            <p className="min-h-12 text-sm leading-relaxed text-muted-foreground">
                                                {module.description}
                                            </p>
                                            <div className="flex flex-wrap items-center gap-3">
                                                <Button asChild>
                                                    <Link href={module.href}>
                                                        Open importer
                                                        <ArrowRight aria-hidden="true" />
                                                    </Link>
                                                </Button>
                                                <a
                                                    href={module.templateUrl}
                                                    download
                                                    className="inline-flex min-h-10 items-center gap-2 rounded-md px-3 text-sm font-semibold text-primary underline-offset-4 transition-colors hover:bg-accent hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none active:scale-[0.98]"
                                                >
                                                    <Download
                                                        aria-hidden="true"
                                                        className="size-4"
                                                    />
                                                    Template
                                                </a>
                                            </div>
                                        </CardContent>
                                    </Card>
                                );
                            })}
                    </section>
                ) : (
                    <section className="max-w-3xl">
                        {selectedModule && renderImportCard(selectedModule)}
                    </section>
                )}
            </div>
        </>
    );
}

function ImportCard({
    title,
    description,
    templateUrl,
    file,
    processing,
    progress,
    error,
    wasSuccessful,
    onFileChange,
    onSubmit,
    children,
}: ImportCardProps) {
    const inputId = `${title.toLowerCase().replaceAll(' ', '-')}-csv`;

    return (
        <Card className="border-border bg-card shadow-sm">
            <CardHeader className="gap-3">
                <div className="flex items-start gap-3">
                    <div className="flex size-11 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary">
                        <FileSpreadsheet
                            aria-hidden="true"
                            className="size-5"
                        />
                    </div>
                    <div className="space-y-1">
                        <CardTitle className="text-lg font-semibold">
                            {title}
                        </CardTitle>
                        <p className="text-sm leading-relaxed text-muted-foreground">
                            {description}
                        </p>
                    </div>
                </div>
            </CardHeader>
            <CardContent className="space-y-6">
                <div className="rounded-lg border border-border bg-muted/40 p-4">
                    {children}
                </div>

                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p className="text-sm font-semibold text-foreground">
                            Start with the matching CSV template
                        </p>
                        <p className="mt-1 text-sm text-muted-foreground">
                            CSV only · max 10 MB · up to 5,000 rows · all rows
                            import together or none do
                        </p>
                    </div>
                    <a
                        href={templateUrl}
                        download
                        className="inline-flex min-h-10 items-center gap-2 rounded-md border border-border bg-background px-4 text-sm font-semibold text-foreground transition-colors hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none active:scale-[0.98]"
                    >
                        <Download aria-hidden="true" className="size-4" />
                        Download template
                    </a>
                </div>

                <form onSubmit={onSubmit} className="space-y-4">
                    <div className="space-y-2">
                        <Label htmlFor={inputId}>Choose completed CSV file</Label>
                        <Input
                            id={inputId}
                            type="file"
                            accept=".csv,text/csv"
                            disabled={processing}
                            aria-invalid={Boolean(error)}
                            onChange={(event) =>
                                onFileChange(event.target.files?.[0] ?? null)
                            }
                        />
                        {file && (
                            <p className="text-sm text-muted-foreground">
                                Selected: {file.name}
                            </p>
                        )}
                        <InputError message={error} />
                    </div>

                    {progress && (
                        <div className="space-y-1">
                            <progress
                                className="h-2 w-full accent-primary"
                                value={progress.percentage}
                                max="100"
                            />
                            <p className="text-sm text-muted-foreground">
                                Uploading {progress.percentage}%
                            </p>
                        </div>
                    )}

                    {wasSuccessful && (
                        <p
                            role="status"
                            className="flex items-center gap-2 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm font-medium text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300"
                        >
                            <CircleCheck aria-hidden="true" className="size-4" />
                            Import completed successfully.
                        </p>
                    )}

                    <Button
                        type="submit"
                        size="lg"
                        disabled={!file || processing}
                        className="min-w-40"
                    >
                        {processing ? 'Importing records…' : 'Import CSV'}
                    </Button>
                </form>
            </CardContent>
        </Card>
    );
}

LegacyDataMigration.layout = (page: ReactNode) => (
    <AdminLayout title="Data Migration">{page}</AdminLayout>
);
