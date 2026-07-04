<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Loan Statement</title>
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
        .status-paid { color: #059669; font-weight: bold; }
        .status-pending { color: #d97706; font-weight: bold; }
        .footer { position: fixed; bottom: -20px; width: 100%; text-align: center; font-size: 10px; color: #9ca3af; }
    </style>
</head>
<body>
    <div class="header">
        <div class="title">Cooperative Loan Statement</div>
        <div>Generated on {{ now()->format('M d, Y') }}</div>
    </div>

    <table class="meta-table">
        <tr>
            <td><strong>Member Name:</strong> {{ $loan->user->name }}</td>
            <td><strong>Loan ID:</strong> {{ $loan->id }}</td>
        </tr>
        <tr>
            <td><strong>Loan Product:</strong> {{ $loan->product->name }}</td>
            <td><strong>Status:</strong> {{ ucfirst($loan->status) }}</td>
        </tr>
        <tr>
            <td><strong>Principal:</strong> NGN {{ number_format($loan->principal_amount, 2) }}</td>
            <td><strong>Total Payable:</strong> NGN {{ number_format($loan->total_payable, 2) }}</td>
        </tr>
        <tr>
            <td><strong>Disbursed On:</strong> {{ $loan->disbursed_at ? $loan->disbursed_at->format('d M, Y') : 'N/A' }}</td>
            <td><strong>Current Balance:</strong> NGN {{ number_format($loan->balance, 2) }}</td>
        </tr>
    </table>

    <h3>Repayment Schedule</h3>
    <table class="data">
        <thead>
            <tr>
                <th>Due Date</th>
                <th class="text-right">Principal</th>
                <th class="text-right">Interest</th>
                <th class="text-right">Total Amount (NGN)</th>
                <th class="text-center">Status</th>
            </tr>
        </thead>
        <tbody>
            @foreach($loan->repayments as $repayment)
                <tr>
                    <td>{{ \Carbon\Carbon::parse($repayment->due_date)->format('d M, Y') }}</td>
                    <td class="text-right">{{ number_format($repayment->principal_portion, 2) }}</td>
                    <td class="text-right">{{ number_format($repayment->interest_portion, 2) }}</td>
                    <td class="text-right">{{ number_format($repayment->amount, 2) }}</td>
                    <td class="text-center">
                        @if($repayment->status === 'paid')
                            <span class="status-paid">Paid on {{ $repayment->paid_at ? \Carbon\Carbon::parse($repayment->paid_at)->format('d M, Y') : '' }}</span>
                        @else
                            <span class="status-pending">Pending</span>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="footer">
        <p>This is an automatically generated document. If you have any questions, please contact the cooperative admin.</p>
    </div>
</body>
</html>
