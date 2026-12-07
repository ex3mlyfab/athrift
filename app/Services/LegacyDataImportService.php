<?php

declare(strict_types=1);

namespace App\Services;

use App\Accounting\JournalLine;
use App\Accounting\JournalPayload;
use App\Accounting\LedgerService;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\SavingsContribution;
use App\Models\SavingsPlan;
use App\Models\User;
use App\Models\UserSavingsAccount;
use Athrift\Shared\Domain\Money;
use Carbon\Carbon;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class LegacyDataImportService
{
    private const MAX_ROWS = 5000;

    private const MAX_REMAINING_MONTHS = 120;

    public const MEMBER_TEMPLATE_HEADERS = [
        'first_name',
        'middle_name',
        'last_name',
        'email',
        'phone',
        'ippis_no',
        'status',
        'monthly_savings_commitment',
        'date_of_birth',
        'gender',
        'residential_address',
        'department',
        'position',
        'cadre',
        'level',
        'grade',
        'identification_type',
        'identification_number',
        'next_of_kin_name',
        'next_of_kin_phone',
        'kyc_status',
    ];

    public const SAVINGS_TEMPLATE_HEADERS = [
        'ippis_no',
        'email',
        'savings_plan',
        'starting_balance',
    ];

    public const LOAN_TEMPLATE_HEADERS = [
        'legacy_loan_reference',
        'ippis_no',
        'email',
        'loan_product',
        'initial_loan_amount',
        'months_remaining',
        'monthly_repayment_amount',
    ];

    public function __construct(
        private readonly SavingsService $savings,
        private readonly LedgerService $ledger,
    ) {}

    /**
     * @return array{created: int, updated: int}
     */
    public function importMemberDetails(UploadedFile $file): array
    {
        $rows = $this->validatedRows($file, ['first_name', 'last_name'], [
            'first_name' => ['required', 'string', 'max:255'],
            'middle_name' => ['nullable', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255', 'required_without:ippis_no'],
            'phone' => ['nullable', 'string', 'max:50'],
            'ippis_no' => ['nullable', 'string', 'max:100', 'required_without:email'],
            'status' => ['nullable', 'in:active,pending,suspended,inactive,exited'],
            'monthly_savings_commitment' => ['nullable', 'numeric', 'decimal:0,2', 'min:0'],
            'date_of_birth' => ['nullable', 'date_format:Y-m-d'],
            'gender' => ['nullable', 'string', 'max:50'],
            'residential_address' => ['nullable', 'string', 'max:2000'],
            'department' => ['nullable', 'string', 'max:255'],
            'position' => ['nullable', 'string', 'max:255'],
            'cadre' => ['nullable', 'string', 'max:255'],
            'level' => ['nullable', 'string', 'max:255'],
            'grade' => ['nullable', 'string', 'max:255'],
            'identification_type' => ['nullable', 'string', 'max:100'],
            'identification_number' => ['nullable', 'string', 'max:255'],
            'next_of_kin_name' => ['nullable', 'string', 'max:255'],
            'next_of_kin_phone' => ['nullable', 'string', 'max:50'],
            'kyc_status' => ['nullable', 'in:pending,submitted,verified,rejected'],
        ]);

        $this->assertUniqueFields($rows, ['email', 'ippis_no']);
        $users = $this->findUsers($rows);

        return DB::transaction(function () use ($rows, $users): array {
            $defaultPlan = SavingsPlan::query()->where('is_default', true)->first();
            $created = 0;
            $updated = 0;

            foreach ($rows as $row) {
                $data = $row['data'];
                $member = $this->resolveMember($data, $users, $row['line']);
                $userValues = array_filter([
                    'first_name' => $data['first_name'],
                    'middle_name' => $data['middle_name'] ?? null,
                    'last_name' => $data['last_name'],
                    'email' => $data['email'],
                    'phone' => $data['phone'] ?? null,
                    'ippis_no' => $data['ippis_no'] ?? null,
                    'status' => $data['status'] ?? null,
                ], static fn (mixed $value): bool => $value !== null && $value !== '');

                if ($member === null) {
                    $member = User::create([
                        ...$userValues,
                        'email' => $data['email'] ?? mb_strtolower((string) $data['ippis_no']).'@athrift.local',
                        'password' => Str::password(48),
                        'type' => 'member',
                        'status' => $data['status'] ?? 'active',
                        'requires_password_change' => true,
                    ]);
                    $member->profile()->create(['kyc_status' => 'pending']);
                    $this->createDefaultSavingsAccount(
                        $member,
                        $defaultPlan,
                        $data['monthly_savings_commitment'] ?? null,
                    );
                    $created++;
                } else {
                    $member->update($userValues);
                    $member->profile()->firstOrCreate([], ['kyc_status' => 'pending']);
                    $updated++;
                }

                $profileValues = array_filter([
                    'date_of_birth' => $data['date_of_birth'] ?? null,
                    'gender' => $data['gender'] ?? null,
                    'residential_address' => $data['residential_address'] ?? null,
                    'department' => $data['department'] ?? null,
                    'position' => $data['position'] ?? null,
                    'cadre' => $data['cadre'] ?? null,
                    'level' => $data['level'] ?? null,
                    'grade' => $data['grade'] ?? null,
                    'identification_type' => $data['identification_type'] ?? null,
                    'identification_number' => $data['identification_number'] ?? null,
                    'next_of_kin_name' => $data['next_of_kin_name'] ?? null,
                    'next_of_kin_phone' => $data['next_of_kin_phone'] ?? null,
                    'kyc_status' => $data['kyc_status'] ?? null,
                ], static fn (mixed $value): bool => $value !== null && $value !== '');

                if ($profileValues !== []) {
                    $member->profile()->firstOrCreate([], ['kyc_status' => 'pending'])
                        ->fill($profileValues)
                        ->save();
                }

                $users['email'][mb_strtolower($member->email)] = $member;

                if ($member->ippis_no !== null) {
                    $users['ippis'][$member->ippis_no] = $member;
                }
            }

            return ['created' => $created, 'updated' => $updated];
        });
    }

    /**
     * @return array{credited: int, skipped: int}
     */
    public function importSavingsStartingBalances(UploadedFile $file, User $actor): array
    {
        $rows = $this->validatedRows($file, ['starting_balance'], [
            'ippis_no' => ['nullable', 'string', 'max:100', 'required_without:email'],
            'email' => ['nullable', 'email', 'max:255', 'required_without:ippis_no'],
            'savings_plan' => ['nullable', 'string', 'max:255'],
            'starting_balance' => ['required', 'numeric', 'decimal:0,2', 'min:0.01'],
        ]);
        $this->assertUniqueFields($rows, ['ippis_no', 'email', 'savings_plan']);

        $users = $this->findUsers($rows);

        return DB::transaction(function () use ($rows, $users, $actor): array {
            $plans = SavingsPlan::query()->get()->keyBy('name');
            $defaultPlan = $plans->firstWhere('is_default', true);
            $accounts = $this->loadSavingsAccounts($users);
            $credited = 0;
            $skipped = 0;
            $seenAccountIds = [];

            foreach ($rows as $row) {
                $data = $row['data'];
                $member = $this->resolveMember($data, $users, $row['line']);
                if ($member === null) {
                    $this->failRow($row['line'], 'No existing member matches this email or IPPIS number.');
                }

                $account = $this->resolveSavingsAccount(
                    $member,
                    $data['savings_plan'] ?? null,
                    $plans,
                    $defaultPlan,
                    $accounts,
                    $row['line'],
                );

                if (isset($seenAccountIds[$account->id])) {
                    $this->failRow($row['line'], 'The file contains more than one starting balance for the same savings account.');
                }

                $seenAccountIds[$account->id] = true;
                $amount = Money::ofNaira((string) $data['starting_balance']);
                $idempotencyKey = 'legacy-opening-balance:'.$account->id;
                $existing = SavingsContribution::query()
                    ->where('user_savings_account_id', $account->id)
                    ->where('idempotency_key', $idempotencyKey)
                    ->first();

                if ($existing !== null) {
                    if (Money::ofNaira((string) $existing->amount)->amountInKobo !== $amount->amountInKobo) {
                        $this->failRow($row['line'], 'This account already has a different migrated starting balance.');
                    }

                    $skipped++;

                    continue;
                }

                try {
                    $this->savings->deposit(
                        $account,
                        $amount->amountInKobo / 100,
                        $idempotencyKey,
                        (string) $actor->id,
                    );
                } catch (DomainException $exception) {
                    $this->failRow($row['line'], $exception->getMessage());
                }

                $credited++;
            }

            return ['credited' => $credited, 'skipped' => $skipped];
        });
    }

    /**
     * @return array{created: int, skipped: int}
     */
    public function importLegacyLoans(UploadedFile $file, User $actor): array
    {
        $rows = $this->validatedRows($file, self::LOAN_TEMPLATE_HEADERS, [
            'legacy_loan_reference' => ['required', 'string', 'max:120'],
            'ippis_no' => ['nullable', 'string', 'max:100', 'required_without:email'],
            'email' => ['nullable', 'email', 'max:255', 'required_without:ippis_no'],
            'loan_product' => ['required', 'string', 'max:255'],
            'initial_loan_amount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01'],
            'months_remaining' => ['required', 'integer', 'min:1', 'max:'.self::MAX_REMAINING_MONTHS],
            'monthly_repayment_amount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01'],
        ]);
        $this->assertUniqueFields($rows, ['legacy_loan_reference']);

        $users = $this->findUsers($rows);
        $products = LoanProduct::query()
            ->where('type', 'cash')
            ->where('is_active', true)
            ->get()
            ->keyBy('name');

        return DB::transaction(function () use ($rows, $users, $products, $actor): array {
            $created = 0;
            $skipped = 0;

            foreach ($rows as $row) {
                $data = $row['data'];
                $member = $this->resolveMember($data, $users, $row['line']);
                if ($member === null) {
                    $this->failRow($row['line'], 'No existing member matches this email or IPPIS number.');
                }

                $product = $products->get($data['loan_product']);
                if ($product === null) {
                    $this->failRow($row['line'], 'The loan product must match an active cash loan product.');
                }

                $principal = Money::ofNaira((string) $data['initial_loan_amount']);
                $monthlyPayment = Money::ofNaira((string) $data['monthly_repayment_amount']);
                $monthsRemaining = (int) $data['months_remaining'];
                $scheduledBalanceKobo = $monthlyPayment->amountInKobo * $monthsRemaining;
                $openingPrincipalKobo = min($principal->amountInKobo, $scheduledBalanceKobo);
                $remainingInterestKobo = $scheduledBalanceKobo - $openingPrincipalKobo;
                $existingLoan = Loan::query()
                    ->where('legacy_reference', $data['legacy_loan_reference'])
                    ->first();

                if ($existingLoan !== null) {
                    $isSameImport = $existingLoan->user_id === $member->id
                        && $existingLoan->loan_product_id === $product->id
                        && Money::ofNaira((string) $existingLoan->principal_amount)->amountInKobo === $principal->amountInKobo
                        && $existingLoan->opening_principal_amount !== null
                        && Money::ofNaira((string) $existingLoan->opening_principal_amount)->amountInKobo === $openingPrincipalKobo
                        && $existingLoan->tenure_months === $monthsRemaining
                        && Money::ofNaira((string) $existingLoan->balance)->amountInKobo === $scheduledBalanceKobo;

                    if (! $isSameImport) {
                        $this->failRow($row['line'], 'This legacy loan reference was already imported with different details.');
                    }

                    $skipped++;

                    continue;
                }

                $loan = Loan::create([
                    'legacy_reference' => $data['legacy_loan_reference'],
                    'user_id' => $member->id,
                    'loan_product_id' => $product->id,
                    'loan_type' => 'cash',
                    'interest_upfront' => false,
                    'interest_rate_category' => 'legacy',
                    'principal_amount' => $principal->toDecimal(),
                    'opening_principal_amount' => Money::ofKobo($openingPrincipalKobo)->toDecimal(),
                    'interest_rate' => $product->interest_rate,
                    'tenure_months' => $monthsRemaining,
                    'total_interest' => Money::ofKobo($remainingInterestKobo)->toDecimal(),
                    'total_payable' => Money::ofKobo($scheduledBalanceKobo)->toDecimal(),
                    'balance' => Money::ofKobo($scheduledBalanceKobo)->toDecimal(),
                    'status' => 'active',
                    'applied_at' => now(),
                    'approved_at' => now(),
                    'approved_by_id' => $actor->id,
                    'disbursed_at' => now(),
                    'notes' => 'Migrated legacy loan; monthly installment is the source amount. Historical repayments are not included.',
                ]);

                $this->createRemainingSchedule(
                    $loan,
                    $monthlyPayment->amountInKobo,
                    $openingPrincipalKobo,
                    $monthsRemaining,
                    $data['legacy_loan_reference'],
                );

                $openingPrincipal = Money::ofKobo($openingPrincipalKobo)->toDecimal();
                $this->ledger->post(new JournalPayload(
                    date: now(),
                    memo: 'Opening principal for migrated loan '.$data['legacy_loan_reference'],
                    lines: [
                        JournalLine::debit('loan.receivable', $openingPrincipal, $member->id, 'Migrated outstanding loan principal'),
                        JournalLine::credit('equity.retained', $openingPrincipal, memo: 'Migrated opening loan balance'),
                    ],
                    idempotencyKey: 'legacy-loan-opening:'.$data['legacy_loan_reference'],
                    source: $loan,
                    actorId: $actor->id,
                ));

                $created++;
            }

            return ['created' => $created, 'skipped' => $skipped];
        });
    }

    /**
     * @param  list<string>  $requiredHeaders
     * @param  array<string, list<string>>  $rules
     * @return list<array{line: int, data: array<string, mixed>}>
     */
    private function validatedRows(UploadedFile $file, array $requiredHeaders, array $rules): array
    {
        $rows = $this->readCsv($file, $requiredHeaders);
        $validated = [];

        foreach ($rows as $row) {
            $data = $row['data'];
            if (isset($data['email']) && $data['email'] !== null) {
                $data['email'] = mb_strtolower($data['email']);
            }

            $validator = Validator::make($data, $rules);
            if ($validator->fails()) {
                $this->failRow($row['line'], implode(' ', $validator->errors()->all()));
            }

            $validated[] = [
                'line' => $row['line'],
                'data' => $validator->validated(),
            ];
        }

        return $validated;
    }

    /**
     * @param  list<string>  $requiredHeaders
     * @return list<array{line: int, data: array<string, ?string>}>
     */
    private function readCsv(UploadedFile $file, array $requiredHeaders): array
    {
        $handle = fopen($file->getPathname(), 'r');
        if ($handle === false) {
            throw ValidationException::withMessages(['file' => 'The uploaded file could not be opened.']);
        }

        try {
            $header = fgetcsv($handle, null, ',', '"', '');
            if ($header === false || $header === [null]) {
                throw ValidationException::withMessages(['file' => 'The CSV file has no header row.']);
            }

            $header = array_map(
                static fn (mixed $value): string => mb_strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $value) ?? '')),
                $header,
            );

            if (in_array('', $header, true) || count($header) !== count(array_unique($header))) {
                throw ValidationException::withMessages(['file' => 'The CSV header contains a blank or duplicate column.']);
            }

            $missingHeaders = array_diff($requiredHeaders, $header);
            if ($missingHeaders !== []) {
                throw ValidationException::withMessages([
                    'file' => 'Missing required columns: '.implode(', ', $missingHeaders).'.',
                ]);
            }

            $rows = [];
            $line = 1;

            while (($values = fgetcsv($handle, null, ',', '"', '')) !== false) {
                $line++;
                if ($values === [null] || count(array_filter($values, static fn (mixed $value): bool => trim((string) $value) !== '')) === 0) {
                    continue;
                }

                if (count($rows) >= self::MAX_ROWS) {
                    throw ValidationException::withMessages([
                        'file' => 'The CSV contains more than '.self::MAX_ROWS.' data rows. Split it into smaller files.',
                    ]);
                }

                if (count($values) > count($header)) {
                    $this->failRow($line, 'The row contains more values than the header.');
                }

                $values = array_pad($values, count($header), null);
                $data = array_combine($header, array_map(
                    static fn (mixed $value): ?string => trim((string) $value) === '' ? null : trim((string) $value),
                    $values,
                ));

                $rows[] = ['line' => $line, 'data' => $data];
            }

            if ($rows === []) {
                throw ValidationException::withMessages(['file' => 'The CSV file contains no data rows.']);
            }

            return $rows;
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param  list<array{line: int, data: array<string, mixed>}>  $rows
     * @param  list<string>  $fields
     */
    private function assertUniqueFields(array $rows, array $fields): void
    {
        foreach ($fields as $field) {
            $seen = [];

            foreach ($rows as $row) {
                $value = $row['data'][$field] ?? null;
                if ($value === null || $value === '') {
                    continue;
                }

                $key = $field === 'email' ? mb_strtolower((string) $value) : (string) $value;
                if (isset($seen[$key])) {
                    $this->failRow($row['line'], 'The '.$field.' value is duplicated in this file.');
                }

                $seen[$key] = true;
            }
        }
    }

    /**
     * @param  list<array{line: int, data: array<string, mixed>}>  $rows
     * @return array{email: array<string, User>, ippis: array<string, User>}
     */
    private function findUsers(array $rows): array
    {
        $emails = [];
        $ippis = [];

        foreach ($rows as $row) {
            if (! empty($row['data']['email'])) {
                $emails[] = mb_strtolower((string) $row['data']['email']);
            } elseif (! empty($row['data']['ippis_no'])) {
                $emails[] = mb_strtolower((string) $row['data']['ippis_no']).'@athrift.local';
            }
            if (! empty($row['data']['ippis_no'])) {
                $ippis[] = (string) $row['data']['ippis_no'];
            }
        }

        $byEmail = [];
        $byIppis = [];

        foreach (array_chunk(array_values(array_unique($emails)), 400) as $chunk) {
            User::withTrashed()->whereIn('email', $chunk)->get()->each(
                static function (User $user) use (&$byEmail): void {
                    $byEmail[mb_strtolower($user->email)] = $user;
                },
            );
        }

        foreach (array_chunk(array_values(array_unique($ippis)), 400) as $chunk) {
            User::withTrashed()->whereIn('ippis_no', $chunk)->get()->each(
                static function (User $user) use (&$byIppis): void {
                    if ($user->ippis_no !== null) {
                        $byIppis[$user->ippis_no] = $user;
                    }
                },
            );
        }

        return ['email' => $byEmail, 'ippis' => $byIppis];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array{email: array<string, User>, ippis: array<string, User>}  $users
     */
    private function resolveMember(array $data, array &$users, int $line): ?User
    {
        $lookupEmail = $data['email'] ?? (
            isset($data['ippis_no']) ? mb_strtolower((string) $data['ippis_no']).'@athrift.local' : null
        );
        $byEmail = $lookupEmail !== null ? ($users['email'][mb_strtolower((string) $lookupEmail)] ?? null) : null;
        $byIppis = isset($data['ippis_no']) ? ($users['ippis'][(string) $data['ippis_no']] ?? null) : null;

        if ($byEmail !== null && $byIppis !== null && ! $byEmail->is($byIppis)) {
            $this->failRow($line, 'The email and IPPIS number identify different accounts.');
        }

        $member = $byIppis ?? $byEmail;
        if ($member === null) {
            return null;
        }

        if (
            isset($data['ippis_no'])
            && $member->ippis_no !== null
            && $member->ippis_no !== (string) $data['ippis_no']
        ) {
            $this->failRow($line, 'The email belongs to a member with a different IPPIS number.');
        }

        if ($member->trashed()) {
            $this->failRow($line, 'The identifier belongs to a deleted account.');
        }

        if ($member->type !== 'member') {
            $this->failRow($line, 'The identifier belongs to a non-member account.');
        }

        return $member;
    }

    private function createDefaultSavingsAccount(User $member, ?SavingsPlan $plan, ?string $commitment): void
    {
        if ($plan === null) {
            return;
        }

        $account = $member->savingsAccounts()->create([
            'savings_plan_id' => $plan->id,
            'balance' => '0.00',
            'status' => 'active',
            'maturity_date' => null,
        ]);

        if ($commitment === null || Money::ofNaira($commitment)->amountInKobo <= 0) {
            return;
        }

        $account->recurringDebits()->create([
            'amount' => Money::ofNaira($commitment)->toDecimal(),
            'frequency' => 'monthly',
            'next_run_date' => now()->addMonthNoOverflow()->toDateString(),
            'status' => 'active',
        ]);
    }

    /**
     * @param  array{email: array<string, User>, ippis: array<string, User>}  $users
     * @return array<string, list<UserSavingsAccount>>
     */
    private function loadSavingsAccounts(array $users): array
    {
        $memberIds = collect($users['email'])
            ->merge($users['ippis'])
            ->filter(fn (User $user): bool => $user->type === 'member' && ! $user->trashed())
            ->map(fn (User $user): string => $user->id)
            ->unique()
            ->values()
            ->all();

        $accountsByMember = [];

        foreach (array_chunk($memberIds, 400) as $chunk) {
            UserSavingsAccount::query()
                ->with('savingsPlan')
                ->whereIn('user_id', $chunk)
                ->get()
                ->each(function (UserSavingsAccount $account) use (&$accountsByMember): void {
                    $accountsByMember[$account->user_id][] = $account;
                });
        }

        return $accountsByMember;
    }

    /**
     * @param  Collection<string, SavingsPlan>  $plans
     * @param  array<string, list<UserSavingsAccount>>  $accounts
     */
    private function resolveSavingsAccount(
        User $member,
        ?string $planName,
        Collection $plans,
        ?SavingsPlan $defaultPlan,
        array &$accounts,
        int $line,
    ): UserSavingsAccount {
        $memberAccounts = $accounts[$member->id] ?? [];
        $plan = $planName !== null ? $plans->get($planName) : $defaultPlan;

        if ($planName !== null && $plan === null) {
            $this->failRow($line, 'The savings plan does not exist.');
        }

        if ($plan === null) {
            if (count($memberAccounts) === 1) {
                return $memberAccounts[0];
            }

            $this->failRow($line, 'Choose a savings plan because this member has no default plan or more than one account.');
        }

        foreach ($memberAccounts as $account) {
            if ($account->savings_plan_id === $plan->id) {
                return $account;
            }
        }

        $account = $member->savingsAccounts()->create([
            'savings_plan_id' => $plan->id,
            'balance' => '0.00',
            'status' => 'active',
        ]);
        $account->setRelation('savingsPlan', $plan);
        $accounts[$member->id][] = $account;

        return $account;
    }

    private function createRemainingSchedule(
        Loan $loan,
        int $monthlyPaymentKobo,
        int $openingPrincipalKobo,
        int $monthsRemaining,
        string $legacyReference,
    ): void {
        $basePrincipalKobo = intdiv($openingPrincipalKobo, $monthsRemaining);
        $principalRemainderKobo = $openingPrincipalKobo % $monthsRemaining;
        $dueDate = Carbon::today();

        for ($index = 0; $index < $monthsRemaining; $index++) {
            $principalPortionKobo = $basePrincipalKobo + ($index < $principalRemainderKobo ? 1 : 0);
            $interestPortionKobo = $monthlyPaymentKobo - $principalPortionKobo;

            $loan->repayments()->create([
                'amount' => Money::ofKobo($monthlyPaymentKobo)->toDecimal(),
                'principal_portion' => Money::ofKobo($principalPortionKobo)->toDecimal(),
                'interest_portion' => Money::ofKobo($interestPortionKobo)->toDecimal(),
                'due_date' => $dueDate->copy()->addMonthsNoOverflow($index + 1)->toDateString(),
                'status' => 'pending',
                'idempotency_key' => 'legacy-import:'.$legacyReference.':'.($index + 1),
            ]);
        }
    }

    private function failRow(int $line, string $message): never
    {
        throw ValidationException::withMessages([
            'file' => 'Row '.$line.': '.$message,
        ]);
    }
}
