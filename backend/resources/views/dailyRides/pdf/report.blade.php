<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Daily Rides Report</title>
    <style>
        body { font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 10.5px; color: #1e293b; margin: 14px; }
        h2 { margin: 0 0 4px 0; font-size: 16px; color: #1e3a8a; }
        h3 { margin: 14px 0 6px 0; font-size: 12px; color: #334155; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        th, td { border: 1px solid #cbd5e1; padding: 6px; text-align: left; }
        th { background: #f1f5f9; font-weight: bold; }
    </style>
</head>
<body>
    <h2>SBD Daily Rides — Revenue &amp; Operations Report</h2>
    <div style="margin-bottom: 10px; color: #475569;">Period: {{ $report['start_date'] }} to {{ $report['end_date'] }}</div>

    <h3>Summary Metrics</h3>
    <table>
        <tbody>
            @foreach($report['summary'] as $k => $v)
            <tr>
                <td><strong>{{ ucwords(str_replace('_', ' ', $k)) }}</strong></td>
                <td>{{ is_numeric($v) && (str_contains($k, 'collection') || str_contains($k, 'payment') || str_contains($k, 'refund')) ? 'INR ' . number_format($v, 2) : $v }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>

    <h3>Route-wise Revenue</h3>
    <table>
        <thead><tr><th>Route</th><th>Trips</th><th>Booked Seats</th><th>Revenue (INR)</th></tr></thead>
        <tbody>
            @forelse($report['route_revenue'] as $r)
            <tr><td>{{ $r['route_name'] }}</td><td>{{ $r['trips'] }}</td><td>{{ $r['seats'] }}</td><td>{{ number_format($r['revenue'], 2) }}</td></tr>
            @empty
            <tr><td colspan="4">No route data.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h3>Vehicle-wise Revenue</h3>
    <table>
        <thead><tr><th>Registration No.</th><th>Model</th><th>Trips</th><th>Booked Seats</th><th>Revenue (INR)</th></tr></thead>
        <tbody>
            @forelse($report['vehicle_revenue'] as $v)
            <tr><td>{{ $v['registration_number'] }}</td><td>{{ $v['car_name'] }}</td><td>{{ $v['trips'] }}</td><td>{{ $v['seats'] }}</td><td>{{ number_format($v['revenue'], 2) }}</td></tr>
            @empty
            <tr><td colspan="5">No vehicle data.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
