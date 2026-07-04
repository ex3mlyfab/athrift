<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Savings Statement</title>
    <style>
        body { font-family: 'Helvetica', 'Arial', sans-serif; font-size: 14px; color: #333; }
        .header { text-align: center; margin-bottom: 30px; border-bottom: 2px solid #2563eb; padding-bottom: 10px; }
        .title { font-size: 24px; font-weight: bold; color: #1e3a8a; }
        .meta-table { width: 100%; margin-bottom: 30px; }
        .meta-table td { padding: 5px 0; }
        table.data { width: 100%; border-collapse: collapse; margin-top: 20px; }
        table.data th, table.data td { border: 1px solid #ddd; padding: 10px; text-align: left; }
        table.data th { background-color: #f3f4f6; color: #1f2937; }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .total-row { font-weight: bold; background-color: #f9fafb; }
        .footer { position: fixed; bottom: -20px; width: 100%; text-align: center; font-size: 10px; color: #9ca3af; }
    </style>
</head>
<body>
    <div class="header">
        <div class="title">Cooperative Savings Statement</div>
        <div>Generated on {{ now()->format('M d, Y') }}</div>
    </div>

    <table class="meta-table">
        <tr>
            <td><strong>Member Name:</strong> {{ $account->user->name }}</td>
            <td><strong>Account ID:</strong> {{ $account->id }}</td>
        </tr>
        <tr>
            <td><strong>Savings Plan:</strong> {{ $account->savingsPlan->name }}</td>
            <td><strong>Current Balance:</strong> NGN {{ number_format($account->balance, 2) }}</td>
        </tr>
    </table>

    <h3>Transaction History</h3>
    <table class="data">
        <thead>
            <tr>
                <th>Date</th>
                <th>Type</th>
                <th>Description</th>
                <th class="text-right">Amount (NGN)</th>
            </tr>
        </thead>
        <tbody>
            @forelse($transactions as $tx)
                <tr>
                    <td>{{ $tx->created_at->format('d M, Y') }}</td>
                    <td>Deposit</td>
                    <td>Savings Contribution</td>
                    <td class="text-right">{{ number_format($tx->amount, 2) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="4" class="text-center">No transactions found for this account.</td>
                </tr>
            @endforelse
            <tr class="total-row">
                <td colspan="3" class="text-right">Total Contributions</td>
                <td class="text-right">{{ number_format($transactions->sum('amount'), 2) }}</td>
            </tr>
        </tbody>
    </table>

    <div class="footer">
        <p>This is an automatically generated document. If you have any questions, please contact the cooperative admin.</p>
    </div>
</body>
</html>
