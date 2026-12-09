<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Passenger Manifest - {{ $trip->trip_code }}</title>
    <style>
        body { font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 10.5px; color: #1e293b; margin: 14px; }
        h2 { margin: 0 0 4px 0; font-size: 16px; color: #1e3a8a; }
        .meta { margin-bottom: 12px; font-size: 10px; color: #475569; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th, td { border: 1px solid #cbd5e1; padding: 6px; text-align: left; }
        th { background: #f1f5f9; font-weight: bold; font-size: 10px; }
    </style>
</head>
<body>
    <h2>SBD Tour &amp; Travels — Passenger Manifest ({{ $trip->trip_code }})</h2>
    <div class="meta">
        <strong>Route:</strong> {{ $trip->route?->route_name }} |
        <strong>Date:</strong> {{ $trip->journey_date?->format('d M Y') }} |
        <strong>Time:</strong> {{ substr((string) $trip->departure_time, 0, 5) }} – {{ substr((string) $trip->arrival_time, 0, 5) }} |
        <strong>Vehicle:</strong> {{ $trip->physicalVehicle?->registration_number }} ({{ $trip->physicalVehicle?->car?->car_name }}) |
        <strong>Driver:</strong> {{ $trip->driver?->name ?? 'N/A' }}
    </div>

    <table>
        <thead>
            <tr>
                <th>#</th>
                <th>Seat</th>
                <th>Booking ID</th>
                <th>Passenger Name</th>
                <th>Mobile</th>
                <th>Pickup Point</th>
                <th>Drop Point</th>
                <th>Payment</th>
                <th>Boarding</th>
            </tr>
        </thead>
        <tbody>
            @forelse($trip->passengers as $idx => $p)
            <tr>
                <td>{{ $idx + 1 }}</td>
                <td><strong>{{ $p->seat_number }}</strong></td>
                <td>{{ $p->booking?->booking_number }}</td>
                <td>{{ $p->passenger_name }}</td>
                <td>{{ $p->mobile }}</td>
                <td>{{ $p->pickup_point }}</td>
                <td>{{ $p->drop_point }}</td>
                <td>{{ strtoupper($p->booking?->payment_status ?? '-') }}</td>
                <td>{{ ucfirst(str_replace('_', ' ', $p->boarding_status)) }}</td>
            </tr>
            @empty
            <tr>
                <td colspan="9" style="text-align:center; color:#64748b;">No passengers booked for this trip yet.</td>
            </tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
