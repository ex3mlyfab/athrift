<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Credit Statement</title>
    <style>
        body { font-family: 'Helvetica', 'Arial', sans-serif; font-size: 12px; color: #333; }
        .header { text-align: center; margin-bottom: 24px; border-bottom: 2px solid #4f46e5; padding-bottom: 10px; }
        .title { font-size: 22px; font-weight: bold; color: #312e81; }
        .meta { width: 100%; margin-bottom: 20px; }
        .meta td { padding: 4px 0; }
        table.summary { width: 100%; border-collapse: collapse; margin-bottom: 24px; }
        table.summary th, table.summary td { border: 1px solid #ddd; padding: 8px; text-align: right; }
        table.summary th:first-child, table.summary td:first-child { text-align: left; }
        table.summary th { background-color: #eef2ff; color: #312e81; }
        .order { margin-bottom: 20px; page-break-inside: avoid; }
        .order-title { font-size: 13px; font-weight: bold; color: #1e293b; margin-bottom: 4px; }
        .order-meta { font-size: 11px; color: #475569; margin-bottom: 6px; }
        table.data { width: 100%; border-collapse: collapse; margin-bottom: 6px; }
        table.data th, table.data td { border: 1px solid #e2e8f0; padding: 6px 8px; text-align: left; }
        table.data th { background-color: #f8fafc; color: #1f2937; font-size: 11px; }
        .text-right { text-align: right; }
        .status-paid { color: #047857; font-weight: bold; }
        .status-pending { color: #b45309; font-weight: bold; }
        .status-other { color: #475569; }
        .empty { color: #64748b; font-style: italic; padding: 10px 0; }
        .footer { position: fixed; bottom: -20px; width: 100%; text-align: center; font-size: 9px; color: #94a3b8; }
    </style>
</head>
<body>
    <div class="header">
        <div class="title">Cooperative Credit Statement</div>
        <div>Generated on {{ $generatedAt->format('d M, Y') }}</div>
    </div>

    <table class="meta">
        <tr>
            <td><strong>Member Name:</strong> {{ $member->name }}</td>
            <td><strong>Member Email:</strong> {{ $member->email }}</td>
        </tr>
        <tr>
            <td><strong>Total Credit Purchases:</strong> NGN {{ number_format($summary['purchased'], 2) }}</td>
            <td><strong>Total Paid:</strong> NGN {{ number_format($summary['paid'], 2) }}</td>
        </tr>
        <tr>
            <td colspan="2"><strong>Outstanding Balance:</strong> NGN {{ number_format($summary['outstanding'], 2) }}</td>
        </tr>
        @if($from !== null || $to !== null)
            <tr>
                <td colspan="2">
                    <strong>Statement Period:</strong>
                    {{ $from !== null ? \Carbon\Carbon::parse($from)->format('d M, Y') : 'Beginning' }}
                    &ndash;
                    {{ $to !== null ? \Carbon\Carbon::parse($to)->format('d M, Y') : 'Present' }}
                </td>
            </tr>
        @endif
    </table>

    <h3>Credit Purchases</h3>

    @forelse($orders as $order)
        <div class="order">
            <div class="order-title">Order {{ $order['order_no'] ?? $order['id'] }}</div>
            <div class="order-meta">
                Placed {{ \Carbon\Carbon::parse($order['placed_at'])->format('d M, Y') }}
                &middot; Status: {{ ucfirst(str_replace('_', ' ', $order['status'])) }}
                &middot; Total: NGN {{ number_format($order['total_amount'], 2) }}
                &middot; Paid: NGN {{ number_format($order['paid_amount'], 2) }}
                &middot; Outstanding: NGN {{ number_format($order['outstanding'], 2) }}
            </div>

            @if(count($order['payments']) > 0)
                <table class="data">
                    <thead>
                        <tr>
                            <th>Payment Reference</th>
                            <th>Method</th>
                            <th class="text-right">Amount (NGN)</th>
                            <th>Status</th>
                            <th>Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($order['payments'] as $payment)
                            <tr>
                                <td>{{ $payment['reference'] ?? '—' }}</td>
                                <td>{{ ucfirst(str_replace('_', ' ', $payment['method'])) }}</td>
                                <td class="text-right">{{ number_format($payment['amount'], 2) }}</td>
                                <td>
                                    @if($payment['status'] === 'confirmed')
                                        <span class="status-paid">Paid</span>
                                    @elseif($payment['status'] === 'pending')
                                        <span class="status-pending">Outstanding</span>
                                    @else
                                        <span class="status-other">{{ ucfirst($payment['status']) }}</span>
                                    @endif
                                </td>
                                <td>{{ $payment['confirmed_at'] ? \Carbon\Carbon::parse($payment['confirmed_at'])->format('d M, Y') : '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @else
                <div class="empty">No payments recorded.</div>
            @endif

            @if(count($order['returns']) > 0)
                <table class="data">
                    <thead>
                        <tr>
                            <th>Return</th>
                            <th>Reason</th>
                            <th class="text-right">Refund (NGN)</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($order['returns'] as $return)
                            <tr>
                                <td>{{ $return['return_no'] }}</td>
                                <td>{{ $return['reason'] ?? '—' }}</td>
                                <td class="text-right">{{ number_format($return['refund_amount'], 2) }}</td>
                                <td>{{ ucfirst(str_replace('_', ' ', $return['status'])) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    @empty
        <div class="empty">No credit purchases on record.</div>
    @endforelse

    <div class="footer">
        <p>This is an automatically generated document. If you have any questions, please contact the cooperative admin.</p>
    </div>
</body>
</html>