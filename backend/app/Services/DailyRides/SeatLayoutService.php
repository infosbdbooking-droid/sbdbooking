<?php

namespace App\Services\DailyRides;

use App\Models\Car;
use App\Models\VehicleSeatLayout;
use Illuminate\Validation\ValidationException;

class SeatLayoutService
{
    /**
     * Build a sensible default grid layout based on car model name and seat count.
     */
    public function buildDefaultGridForCar(Car $car): array
    {
        $name = strtoupper((string) $car->car_name);
        $totalSeats = max(2, (int) $car->car_seats);

        // Determine sensible presets matching existing SBD Car Fleet
        if (str_contains($name, 'DZIRE') || str_contains($name, 'AMAZE') || $totalSeats <= 5) {
            return $this->presetSedan5();
        }
        if (str_contains($name, 'CARENS') || $totalSeats === 7) {
            return $this->presetMpv7();
        }
        if (str_contains($name, 'INNOVA') || str_contains($name, 'SCORPIO') || $totalSeats === 8) {
            return $this->presetSuv8();
        }
        if (str_contains($name, 'BOLERO') || $totalSeats === 9 || $totalSeats === 10) {
            return $this->presetBolero10();
        }
        if (str_contains($name, 'CRUISER') || ($totalSeats >= 11 && $totalSeats <= 14)) {
            return $this->presetCruiser13();
        }
        if (str_contains($name, 'URBANIA') || ($totalSeats >= 15 && $totalSeats <= 18)) {
            return $this->presetUrbania17();
        }
        if (str_contains($name, 'TRAVELLER') || $totalSeats >= 19) {
            return $this->presetTraveller($totalSeats);
        }

        return $this->generateAutoGrid($totalSeats);
    }

    /**
     * Validate and normalize a seat layout grid submitted by admin.
     */
    public function normalizeAndValidateLayout(
        array $cells,
        int $rows,
        int $cols,
        string $driverPosition = 'right',
        ?int $registeredCapacity = null
    ): array {
        if ($rows < 1 || $rows > 20 || $cols < 2 || $cols > 8) {
            throw ValidationException::withMessages([
                'rows' => ['Grid dimensions must be between 1-20 rows and 2-8 columns.'],
            ]);
        }

        $normalized = [];
        $seatNumbers = [];
        $driverCount = 0;
        $passengerCount = 0;
        $disabledCount = 0;

        foreach ($cells as $cell) {
            $r = (int) ($cell['row'] ?? 0);
            $c = (int) ($cell['col'] ?? 0);
            $type = $cell['type'] ?? 'empty';
            $section = in_array($cell['section'] ?? '', ['front', 'middle', 'rear'])
                ? $cell['section']
                : ($r === 0 ? 'front' : ($r >= $rows - 1 ? 'rear' : 'middle'));
            $seatNo = trim((string) ($cell['seat_no'] ?? ''));

            if (!in_array($type, ['seat', 'driver', 'aisle', 'empty', 'disabled'])) {
                $type = 'empty';
            }

            if ($type === 'driver') {
                $driverCount++;
                $seatNo = 'DRV';
            } elseif ($type === 'seat' || $type === 'disabled') {
                if ($seatNo === '') {
                    $seatNo = 'S' . ($passengerCount + $disabledCount + 1);
                }
                $upperNo = strtoupper($seatNo);
                if (in_array($upperNo, $seatNumbers, true)) {
                    throw ValidationException::withMessages([
                        'layout_json' => ["Duplicate seat number '{$seatNo}' detected in seat layout."],
                    ]);
                }
                $seatNumbers[] = $upperNo;
                $seatNo = $upperNo;

                if ($type === 'seat') {
                    $passengerCount++;
                } else {
                    $disabledCount++;
                }
            } else {
                $seatNo = '';
            }

            $normalized[] = [
                'row' => $r,
                'col' => $c,
                'type' => $type,
                'seat_no' => $seatNo,
                'section' => $section,
                'is_disabled' => $type === 'disabled',
            ];
        }

        if ($driverCount !== 1) {
            throw ValidationException::withMessages([
                'layout_json' => ['Exactly 1 driver seat must be configured in the seat layout (driver seat is never bookable).'],
            ]);
        }

        if ($passengerCount < 1) {
            throw ValidationException::withMessages([
                'layout_json' => ['At least 1 active bookable passenger seat is required.'],
            ]);
        }

        $computedRegistered = $driverCount + $passengerCount + $disabledCount;
        if ($registeredCapacity !== null && $registeredCapacity > 0 && $passengerCount > $registeredCapacity) {
            throw ValidationException::withMessages([
                'layout_json' => ["Bookable passenger seats ({$passengerCount}) cannot exceed registered seating capacity ({$registeredCapacity})."],
            ]);
        }

        return [
            'rows' => $rows,
            'cols' => $cols,
            'driver_position' => $driverPosition,
            'registered_capacity' => $registeredCapacity ?: $computedRegistered,
            'passenger_capacity' => $passengerCount,
            'driver_seats' => $driverCount,
            'layout_json' => $normalized,
        ];
    }

    /**
     * Get or auto-create a default seat layout for a Car model.
     */
    public function getOrCreateDefaultForCar(Car $car): VehicleSeatLayout
    {
        $existing = VehicleSeatLayout::where('car_id', $car->id)
            ->orderByDesc('is_default')
            ->first();

        if ($existing) {
            return $existing;
        }

        $grid = $this->buildDefaultGridForCar($car);

        return VehicleSeatLayout::create([
            'car_id' => $car->id,
            'name' => $car->car_name . ' Standard Layout',
            'rows' => $grid['rows'],
            'cols' => $grid['cols'],
            'driver_position' => 'right',
            'registered_capacity' => $grid['registered_capacity'],
            'passenger_capacity' => $grid['passenger_capacity'],
            'driver_seats' => $grid['driver_seats'],
            'layout_json' => $grid['layout_json'],
            'is_default' => true,
        ]);
    }

    private function makeCell(int $row, int $col, string $type, string $seatNo = '', string $section = 'middle'): array
    {
        return [
            'row' => $row,
            'col' => $col,
            'type' => $type,
            'seat_no' => $seatNo,
            'section' => $section,
            'is_disabled' => $type === 'disabled',
        ];
    }

    private function presetSedan5(): array
    {
        // 2 rows x 3 cols: [1A, Aisle, DRV] / [2A, 2B, 2C] -> 4 passenger + 1 driver = 5
        $cells = [
            $this->makeCell(0, 0, 'seat', 'F1', 'front'),
            $this->makeCell(0, 1, 'aisle', '', 'front'),
            $this->makeCell(0, 2, 'driver', 'DRV', 'front'),
            $this->makeCell(1, 0, 'seat', 'R1', 'rear'),
            $this->makeCell(1, 1, 'seat', 'R2', 'rear'),
            $this->makeCell(1, 2, 'seat', 'R3', 'rear'),
        ];

        return [
            'rows' => 2, 'cols' => 3,
            'registered_capacity' => 5, 'passenger_capacity' => 4, 'driver_seats' => 1,
            'layout_json' => $cells,
        ];
    }

    private function presetMpv7(): array
    {
        // 3 rows x 3 cols: [F1, Aisle, DRV] / [M1, Aisle, M2] / [R1, R2, R3] -> 6 passenger + 1 driver = 7
        $cells = [
            $this->makeCell(0, 0, 'seat', 'F1', 'front'),
            $this->makeCell(0, 1, 'aisle', '', 'front'),
            $this->makeCell(0, 2, 'driver', 'DRV', 'front'),
            $this->makeCell(1, 0, 'seat', 'M1', 'middle'),
            $this->makeCell(1, 1, 'aisle', '', 'middle'),
            $this->makeCell(1, 2, 'seat', 'M2', 'middle'),
            $this->makeCell(2, 0, 'seat', 'R1', 'rear'),
            $this->makeCell(2, 1, 'seat', 'R2', 'rear'),
            $this->makeCell(2, 2, 'seat', 'R3', 'rear'),
        ];

        return [
            'rows' => 3, 'cols' => 3,
            'registered_capacity' => 7, 'passenger_capacity' => 6, 'driver_seats' => 1,
            'layout_json' => $cells,
        ];
    }

    private function presetSuv8(): array
    {
        // 3 rows x 3 cols: [F1, Aisle, DRV] / [M1, M2, M3] / [R1, R2, R3] -> 7 passenger + 1 driver = 8
        $cells = [
            $this->makeCell(0, 0, 'seat', 'F1', 'front'),
            $this->makeCell(0, 1, 'aisle', '', 'front'),
            $this->makeCell(0, 2, 'driver', 'DRV', 'front'),
            $this->makeCell(1, 0, 'seat', 'M1', 'middle'),
            $this->makeCell(1, 1, 'seat', 'M2', 'middle'),
            $this->makeCell(1, 2, 'seat', 'M3', 'middle'),
            $this->makeCell(2, 0, 'seat', 'R1', 'rear'),
            $this->makeCell(2, 1, 'seat', 'R2', 'rear'),
            $this->makeCell(2, 2, 'seat', 'R3', 'rear'),
        ];

        return [
            'rows' => 3, 'cols' => 3,
            'registered_capacity' => 8, 'passenger_capacity' => 7, 'driver_seats' => 1,
            'layout_json' => $cells,
        ];
    }

    private function presetBolero10(): array
    {
        // 4 rows x 3 cols: [F1, Aisle, DRV] / [M1, M2, M3] / [M4, M5, Aisle] / [R1, R2, R3] -> 9 passenger + 1 driver = 10
        $cells = [
            $this->makeCell(0, 0, 'seat', 'F1', 'front'),
            $this->makeCell(0, 1, 'aisle', '', 'front'),
            $this->makeCell(0, 2, 'driver', 'DRV', 'front'),
            $this->makeCell(1, 0, 'seat', 'M1', 'middle'),
            $this->makeCell(1, 1, 'seat', 'M2', 'middle'),
            $this->makeCell(1, 2, 'seat', 'M3', 'middle'),
            $this->makeCell(2, 0, 'seat', 'M4', 'middle'),
            $this->makeCell(2, 1, 'aisle', '', 'middle'),
            $this->makeCell(2, 2, 'seat', 'M5', 'middle'),
            $this->makeCell(3, 0, 'seat', 'R1', 'rear'),
            $this->makeCell(3, 1, 'seat', 'R2', 'rear'),
            $this->makeCell(3, 2, 'seat', 'R3', 'rear'),
        ];

        return [
            'rows' => 4, 'cols' => 3,
            'registered_capacity' => 10, 'passenger_capacity' => 9, 'driver_seats' => 1,
            'layout_json' => $cells,
        ];
    }

    private function presetCruiser13(): array
    {
        // 4 rows x 4 cols: 12 passenger + 1 driver = 13
        $cells = [
            $this->makeCell(0, 0, 'seat', 'F1', 'front'),
            $this->makeCell(0, 1, 'seat', 'F2', 'front'),
            $this->makeCell(0, 2, 'aisle', '', 'front'),
            $this->makeCell(0, 3, 'driver', 'DRV', 'front'),

            $this->makeCell(1, 0, 'seat', 'M1', 'middle'),
            $this->makeCell(1, 1, 'seat', 'M2', 'middle'),
            $this->makeCell(1, 2, 'aisle', '', 'middle'),
            $this->makeCell(1, 3, 'seat', 'M3', 'middle'),

            $this->makeCell(2, 0, 'seat', 'M4', 'middle'),
            $this->makeCell(2, 1, 'seat', 'M5', 'middle'),
            $this->makeCell(2, 2, 'aisle', '', 'middle'),
            $this->makeCell(2, 3, 'seat', 'M6', 'middle'),

            $this->makeCell(3, 0, 'seat', 'R1', 'rear'),
            $this->makeCell(3, 1, 'seat', 'R2', 'rear'),
            $this->makeCell(3, 2, 'seat', 'R3', 'rear'),
            $this->makeCell(3, 3, 'seat', 'R4', 'rear'),
        ];

        return [
            'rows' => 4, 'cols' => 4,
            'registered_capacity' => 13, 'passenger_capacity' => 12, 'driver_seats' => 1,
            'layout_json' => $cells,
        ];
    }

    private function presetUrbania17(): array
    {
        // 6 rows x 4 cols: Front(1+DRV), 4 middle rows (2+1 = 12), Rear(3) -> 16 passenger + 1 driver = 17
        $cells = [
            $this->makeCell(0, 0, 'seat', 'F1', 'front'),
            $this->makeCell(0, 1, 'empty', '', 'front'),
            $this->makeCell(0, 2, 'aisle', '', 'front'),
            $this->makeCell(0, 3, 'driver', 'DRV', 'front'),
        ];

        $seatNum = 1;
        for ($r = 1; $r <= 4; $r++) {
            $cells[] = $this->makeCell($r, 0, 'seat', 'S' . $seatNum++, 'middle');
            $cells[] = $this->makeCell($r, 1, 'seat', 'S' . $seatNum++, 'middle');
            $cells[] = $this->makeCell($r, 2, 'aisle', '', 'middle');
            $cells[] = $this->makeCell($r, 3, 'seat', 'S' . $seatNum++, 'middle');
        }

        // Rear 3 seats + 1 empty/aisle -> total 1+12+3 = 16 passengers
        $cells[] = $this->makeCell(5, 0, 'seat', 'R1', 'rear');
        $cells[] = $this->makeCell(5, 1, 'seat', 'R2', 'rear');
        $cells[] = $this->makeCell(5, 2, 'empty', '', 'rear');
        $cells[] = $this->makeCell(5, 3, 'seat', 'R3', 'rear');

        return [
            'rows' => 6, 'cols' => 4,
            'registered_capacity' => 17, 'passenger_capacity' => 16, 'driver_seats' => 1,
            'layout_json' => $cells,
        ];
    }

    private function presetTraveller(int $totalSeats = 26): array
    {
        $passengerTarget = max(8, $totalSeats - 1);
        $cols = 5; // 2 left + aisle + 2 right (2x2 pushback coach)
        $cells = [
            $this->makeCell(0, 0, 'seat', 'F1', 'front'),
            $this->makeCell(0, 1, 'empty', '', 'front'),
            $this->makeCell(0, 2, 'aisle', '', 'front'),
            $this->makeCell(0, 3, 'empty', '', 'front'),
            $this->makeCell(0, 4, 'driver', 'DRV', 'front'),
        ];

        $created = 1;
        $row = 1;
        $sIdx = 1;

        while ($created < $passengerTarget) {
            $remaining = $passengerTarget - $created;
            if ($remaining <= 5) {
                for ($c = 0; $c < $cols; $c++) {
                    if ($created < $passengerTarget) {
                        $cells[] = $this->makeCell($row, $c, 'seat', 'S' . $sIdx++, 'rear');
                        $created++;
                    } else {
                        $cells[] = $this->makeCell($row, $c, 'empty', '', 'rear');
                    }
                }
            } else {
                $cells[] = $this->makeCell($row, 0, 'seat', 'S' . $sIdx++, 'middle');
                $cells[] = $this->makeCell($row, 1, 'seat', 'S' . $sIdx++, 'middle');
                $cells[] = $this->makeCell($row, 2, 'aisle', '', 'middle');
                $cells[] = $this->makeCell($row, 3, 'seat', 'S' . $sIdx++, 'middle');
                $cells[] = $this->makeCell($row, 4, 'seat', 'S' . $sIdx++, 'middle');
                $created += 4;
            }
            $row++;
        }

        return [
            'rows' => $row,
            'cols' => $cols,
            'registered_capacity' => $created + 1,
            'passenger_capacity' => $created,
            'driver_seats' => 1,
            'layout_json' => $cells,
        ];
    }

    private function generateAutoGrid(int $totalSeats): array
    {
        return $this->presetTraveller($totalSeats);
    }
}
