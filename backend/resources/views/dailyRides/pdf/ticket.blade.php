<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Seat Ticket - {{ $booking->booking_number }}</title>
    <style>
        body { font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 11px; color: #1e293b; margin: 16px; }
        .header { border-bottom: 2px solid #2563eb; padding-bottom: 10px; margin-bottom: 14px; display: table; width: 100%; }
        .header-left { display: table-cell; vertical-align: middle; }
        .header-right { display: table-cell; text-align: right; vertical-align: middle; }
        .brand { font-size: 18px; font-weight: bold; color: #1e3a8a; }
        .badge { display: inline-block; padding: 3px 8px; border-radius: 4px; font-size: 9px; font-weight: bold; text-transform: uppercase; }
        .badge-green { background: #dcfce7; color: #166534; }
        .badge-amber { background: #fef3c7; color: #92400e; }
        .badge-red { background: #fee2e2; color: #991b1b; }
        .box { border: 1px solid #cbd5e1; border-radius: 6px; padding: 10px; margin-bottom: 12px; }
        .box-title { font-size: 10px; font-weight: bold; text-transform: uppercase; color: #64748b; margin-bottom: 6px; border-bottom: 1px solid #e2e8f0; padding-bottom: 4px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #e2e8f0; padding: 6px 8px; text-align: left; font-size: 10.5px; }
        th { background: #f8fafc; font-weight: bold; color: #334155; }
        .text-right { text-align: right; }
        .footer { margin-top: 16px; font-size: 9.5px; color: #64748b; text-align: center; border-top: 1px solid #e2e8f0; padding-top: 8px; }
    </style>
</head>
<body>
    <div class="header">
        <div class="header-left">
            <div class="brand">SBD TOUR &amp; TRAVELS</div>
            <div>Daily Shared Ride – Seat Reservation Ticket</div>
        </div>
        <div class="header-right">
            <div style="font-size: 13px; font-weight: bold;">#{{ $booking->booking_number }}</div>
            <div>
                <span class="badge {{ $booking->booking_status === 'confirmed' ? 'badge-green' : ($booking->booking_status === 'cancelled' ? 'badge-red' : 'badge-amber') }}">
                    {{ strtoupper($booking->booking_status) }}
                </span>
                <span class="badge {{ $booking->payment_status === 'paid' ? 'badge-green' : 'badge-amber' }}">
                    PAY: {{ strtoupper($booking->payment_status) }}
                </span>
            </div>
        </div>
    </div>

    <div class="box">
        <div class="box-title">Trip &amp; Vehicle Details</div>
        <table>
            <tr>
                <td><strong>Route:</strong> {{ $booking->trip?->route?->route_name }} ({{ $booking->trip?->route?->route_code }})</td>
                <td><strong>Trip Code:</strong> {{ $booking->trip?->trip_code }}</td>
            </tr>
            <tr>
                <td><strong>Journey Date:</strong> {{ $booking->trip?->journey_date?->format('d M Y') }}</td>
                <td><strong>Departure / Arrival:</strong> {{ substr((string) $booking->trip?->departure_time, 0, 5) }} → {{ substr((string) $booking->trip?->arrival_time, 0, 5) }}</td>
            </tr>
            <tr>
                <td><strong>Pickup Point:</strong> {{ $booking->pickup_point }}</td>
                <td><strong>Drop Point:</strong> {{ $booking->drop_point }}</td>
            </tr>
            <tr>
                <td><strong>Vehicle:</strong> {{ $booking->trip?->physicalVehicle?->car?->car_name }} ({{ $booking->trip?->physicalVehicle?->registration_number }})</td>
                <td><strong>Driver:</strong> {{ $booking->trip?->driver?->name ?? 'Assigned at Departure' }} {{ $booking->trip?->driver?->mobile ? '(' . $booking->trip->driver->mobile . ')' : '' }}</td>
            </tr>
        </table>
    </div>

    <div class="box">
        <div class="box-title">Passenger &amp; Seat Details ({{ implode(', ', $booking->seat_numbers_json ?? []) }})</div>
        <table>
            <thead>
                <tr>
                    <th>Seat</th>
                    <th>Passenger Name</th>
                    <th>Mobile</th>
                    <th>Pickup</th>
                    <th>Drop</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                @foreach($booking->passengers as $p)
                <tr>
                    <td><strong>{{ $p->seat_number }}</strong></td>
                    <td>{{ $p->passenger_name }} {{ $p->age ? "({$p->age}y" . ($p->gender ? ', ' . ucfirst($p->gender) : '') . ')' : '' }}</td>
                    <td>{{ $p->mobile }}</td>
                    <td>{{ $p->pickup_point }}</td>
                    <td>{{ $p->drop_point }}</td>
                    <td>{{ ucfirst(str_replace('_', ' ', $p->boarding_status)) }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="box">
        <div class="box-title">Fare &amp; Payment Summary</div>
        <table>
            <tr>
                <td>Seats: {{ $booking->passenger_count }} × INR {{ number_format($booking->fare_per_seat, 2) }}</td>
                <td class="text-right"><strong>Total Fare: INR {{ number_format($booking->total_fare, 2) }}</strong></td>
            </tr>
            <tr>
                <td>Payment Method: {{ strtoupper(str_replace('_', ' ', $booking->payment_method)) }} | Source: {{ ucfirst($booking->booking_source) }}</td>
                <td class="text-right">Paid: INR {{ number_format($booking->paid_amount, 2) }} | Balance: INR {{ number_format(max(0, $booking->total_fare - $booking->paid_amount), 2) }}</td>
            </tr>
        </table>
    </div>

    <div class="footer">
        Please reach the pickup point 10 minutes before departure. Support: sbdbooking.com
    </div>
</body>
</html>
