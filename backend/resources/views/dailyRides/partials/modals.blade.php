<style>.pac-container { z-index: 99999 !important; }</style>

{{-- ================= 1. ADD / EDIT ROUTE MODAL ================= --}}
<div id="modalRoute" class="fixed inset-0 bg-slate-900/60 hidden items-center justify-center z-50 p-3 overflow-y-auto">
    <div class="bg-white w-full max-w-4xl rounded-xl shadow-xl border border-slate-200 overflow-hidden my-auto max-h-[92vh] flex flex-col">
        <div class="px-5 py-3.5 border-b border-slate-200 flex items-center justify-between bg-slate-50">
            <h3 id="modalRouteTitle" class="text-sm font-bold text-slate-800">Add Daily Ride Route</h3>
            <button type="button" class="close-dr-modal text-slate-400 hover:text-slate-700 text-lg">&times;</button>
        </div>
        <form id="formRoute" class="p-5 overflow-y-auto space-y-4 text-[13px]">
            <input type="hidden" id="rt_id">
            <input type="hidden" id="rt_from_lat">
            <input type="hidden" id="rt_from_lng">
            <input type="hidden" id="rt_to_lat">
            <input type="hidden" id="rt_to_lng">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Route Name <span class="text-red-500">*</span></label>
                    <input type="text" id="rt_name" required placeholder="e.g. Kotma → Anuppur Station"
                        class="w-full px-3 py-1.5 border border-slate-300 rounded-lg text-xs">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Starting Location <span class="text-red-500">*</span></label>
                    <input type="text" id="rt_from" required autocomplete="off" placeholder="Search starting location..."
                        class="w-full px-3 py-1.5 border border-slate-300 rounded-lg text-xs">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Destination Location <span class="text-red-500">*</span></label>
                    <input type="text" id="rt_to" required autocomplete="off" placeholder="Search destination location..."
                        class="w-full px-3 py-1.5 border border-slate-300 rounded-lg text-xs">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Estimated Distance (km) <span class="text-red-500">*</span></label>
                    <input type="number" step="0.1" min="0" id="rt_distance" required
                        class="w-full px-3 py-1.5 border border-slate-300 rounded-lg text-xs">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Estimated Duration (mins) <span class="text-red-500">*</span></label>
                    <input type="number" min="5" id="rt_duration" required value="60"
                        class="w-full px-3 py-1.5 border border-slate-300 rounded-lg text-xs">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Default Fare / Seat (₹) <span class="text-red-500">*</span></label>
                    <input type="number" step="0.01" min="0" id="rt_fare" required
                        class="w-full px-3 py-1.5 border border-slate-300 rounded-lg text-xs">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Status</label>
                    <select id="rt_status" class="w-full px-3 py-1.5 border border-slate-300 rounded-lg text-xs">
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>
                </div>
            </div>

            {{-- Live Route Map Preview --}}
            <div class="border border-slate-200 rounded-xl overflow-hidden bg-slate-50">
                <div class="px-3 py-1.5 border-b border-slate-200 flex items-center justify-between bg-white">
                    <span class="text-xs font-semibold text-slate-700"><i class="fas fa-route text-blue-600 mr-1"></i>Route Preview</span>
                    <span id="dr_map_status" class="text-[11px] text-slate-500">Type in location search boxes and pick from suggestions</span>
                </div>
                <div id="dr_route_map" class="w-full h-48 bg-slate-100"></div>
            </div>

            <div class="border-t border-slate-200 pt-3">
                <div class="flex items-center justify-between mb-2">
                    <h4 class="text-xs font-bold uppercase tracking-wider text-slate-700">Intermediate Pickup &amp; Drop Stops</h4>
                    <button type="button" id="btnAddRouteStop" class="px-2.5 py-1 bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-200 rounded-lg text-xs font-semibold">
                        + Add Stop
                    </button>
                </div>
                <div id="rt_stops_wrap" class="space-y-2"></div>
            </div>

            <div class="flex justify-end gap-2 pt-3 border-t border-slate-200">
                <button type="button" class="close-dr-modal px-4 py-1.5 bg-slate-200 hover:bg-slate-300 text-slate-700 rounded-lg text-xs font-semibold">Cancel</button>
                <button type="submit" id="btnSaveRoute" class="px-4 py-1.5 bg-blue-600 hover:bg-blue-700 text-white rounded-lg text-xs font-semibold">Save Route</button>
            </div>
        </form>
    </div>
</div>

{{-- ================= 2. CREATE / EDIT SCHEDULE DRAWER ================= --}}
<div id="modalSchedule" class="fixed inset-0 bg-slate-900/60 hidden justify-end z-50">
    <div class="bg-white w-full max-w-2xl h-full shadow-2xl border-l border-slate-200 flex flex-col">
        <div class="px-5 py-3.5 border-b border-slate-200 flex items-center justify-between bg-slate-50">
            <h3 id="modalScheduleTitle" class="text-sm font-bold text-slate-800">Create Recurring Schedule</h3>
            <button type="button" class="close-dr-modal text-slate-400 hover:text-slate-700 text-lg">&times;</button>
        </div>
        <form id="formSchedule" class="p-5 overflow-y-auto flex-1 space-y-4 text-[13px]">
            <input type="hidden" id="sch_id">

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div class="sm:col-span-2">
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Schedule Name <span class="text-red-500">*</span></label>
                    <input type="text" id="sch_name" required placeholder="e.g. Morning 6 AM Station Express"
                        class="w-full px-3 py-1.5 border border-slate-300 rounded-lg text-xs">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Route <span class="text-red-500">*</span></label>
                    <select id="sch_route_id" required class="w-full px-2.5 py-1.5 border border-slate-300 rounded-lg text-xs">
                        <option value="">-- Select Route --</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Car Model <span class="text-red-500">*</span></label>
                    <select id="sch_car_id" required class="w-full px-2.5 py-1.5 border border-slate-300 rounded-lg text-xs">
                        <option value="">-- Select Car Model --</option>
                        @foreach($cars as $c)
                        <option value="{{ $c->id }}" data-seats="{{ $c->car_seats }}">{{ $c->car_name }} ({{ $c->car_seats }} seats)</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Vehicle Number <span class="text-red-500">*</span></label>
                    <input type="text" id="sch_vehicle_reg" list="dr_vehicle_datalist" required
                        placeholder="e.g. MP-18-AB-1234"
                        class="w-full px-3 py-1.5 border border-slate-300 rounded-lg text-xs uppercase">
                    <datalist id="dr_vehicle_datalist">
                        @foreach($vehicles as $v)
                        <option value="{{ $v->registration_number }}">{{ $v->car?->car_name }} ({{ $v->bookable_passenger_capacity }} pax)</option>
                        @endforeach
                    </datalist>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Assigned Driver</label>
                    <input type="text" id="sch_driver_name" list="dr_driver_datalist"
                        placeholder="Enter driver name (optional)"
                        class="w-full px-3 py-1.5 border border-slate-300 rounded-lg text-xs">
                    <datalist id="dr_driver_datalist">
                        @foreach($drivers as $d)
                        <option value="{{ $d->name }}">{{ $d->mobile }}</option>
                        @endforeach
                    </datalist>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Departure Time <span class="text-red-500">*</span></label>
                    <input type="time" id="sch_dep_time" required class="w-full px-3 py-1.5 border border-slate-300 rounded-lg text-xs">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Expected Arrival Time <span class="text-red-500">*</span></label>
                    <input type="time" id="sch_arr_time" required class="w-full px-3 py-1.5 border border-slate-300 rounded-lg text-xs">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Passenger Capacity</label>
                    <input type="number" min="1" max="80" id="sch_pax_cap" required class="w-full px-3 py-1.5 border border-slate-300 rounded-lg text-xs font-bold">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Fare Per Seat (₹) <span class="text-red-500">*</span></label>
                    <input type="number" step="0.01" min="0" id="sch_fare" required class="w-full px-3 py-1.5 border border-slate-300 rounded-lg text-xs">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Booking Cutoff (mins before dep.)</label>
                    <input type="number" min="0" id="sch_cutoff" value="15" class="w-full px-3 py-1.5 border border-slate-300 rounded-lg text-xs">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Frequency <span class="text-red-500">*</span></label>
                    <select id="sch_frequency" class="w-full px-2.5 py-1.5 border border-slate-300 rounded-lg text-xs">
                        <option value="daily">Daily</option>
                        <option value="weekly">Selected Weekdays</option>
                        <option value="one_time">One-Time Trip</option>
                    </select>
                </div>
            </div>

            {{-- Weekdays Checkboxes --}}
            <div id="sch_weekdays_box" class="hidden bg-slate-50 p-3 rounded-lg border border-slate-200">
                <label class="block text-xs font-semibold text-slate-600 mb-1.5">Select Operating Weekdays</label>
                <div class="flex flex-wrap gap-2 text-xs">
                    @foreach([1=>'Mon',2=>'Tue',3=>'Wed',4=>'Thu',5=>'Fri',6=>'Sat',7=>'Sun'] as $num => $lbl)
                    <label class="inline-flex items-center gap-1 px-2.5 py-1 bg-white border border-slate-300 rounded cursor-pointer">
                        <input type="checkbox" class="sch-weekday" value="{{ $num }}" checked> {{ $lbl }}
                    </label>
                    @endforeach
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Start Date <span class="text-red-500">*</span></label>
                    <input type="date" id="sch_start_date" required value="{{ now(config('daily_rides.timezone', 'Asia/Kolkata'))->format('Y-m-d') }}"
                        class="w-full px-3 py-1.5 border border-slate-300 rounded-lg text-xs">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">End Date</label>
                    <input type="date" id="sch_end_date" disabled class="w-full px-3 py-1.5 border border-slate-300 rounded-lg text-xs disabled:bg-slate-100">
                </div>
                <div class="pb-1.5">
                    <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 cursor-pointer">
                        <input type="checkbox" id="sch_no_end" checked class="rounded text-blue-600"> No End Date
                    </label>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 cursor-pointer">
                    <input type="checkbox" id="sch_online_enabled" checked class="rounded text-blue-600"> Online Booking Enabled
                </label>
                <div>
                    <select id="sch_status" class="w-full px-2.5 py-1.5 border border-slate-300 rounded-lg text-xs">
                        <option value="active">Active</option>
                        <option value="paused">Paused</option>
                        <option value="inactive">Inactive</option>
                    </select>
                </div>
            </div>

            {{-- Edit Scope (shown only when editing existing schedule) --}}
            <div id="sch_edit_scope_box" class="hidden bg-amber-50 border border-amber-200 rounded-lg p-3">
                <label class="block text-xs font-bold text-amber-900 mb-1">Apply Schedule Changes To:</label>
                <select id="sch_apply_scope" class="w-full px-2.5 py-1.5 bg-white border border-amber-300 rounded-lg text-xs">
                    <option value="future_trips">Update Schedule &amp; All Upcoming Trips</option>
                    <option value="schedule_only">Schedule Template Only (Future newly generated trips)</option>
                </select>
            </div>

            {{-- Add Return Trip Option (for new schedule creation) --}}
            <div id="sch_return_trip_section" class="border-t border-slate-200 pt-3 space-y-3">
                <label class="inline-flex items-center gap-2 text-xs font-bold text-blue-700 cursor-pointer">
                    <input type="checkbox" id="sch_add_return" class="rounded text-blue-600">
                    <i class="fas fa-exchange-alt"></i> Add Return Trip Schedule (Same Vehicle)
                </label>
                <div id="sch_return_fields" class="hidden grid grid-cols-1 sm:grid-cols-2 gap-3 bg-blue-50/60 border border-blue-200 rounded-lg p-3">
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Return Route</label>
                        <select id="sch_ret_route_id" class="w-full px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs"></select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Return Departure Time</label>
                        <input type="time" id="sch_ret_dep_time" class="w-full px-3 py-1.5 bg-white border border-slate-300 rounded-lg text-xs">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Return Arrival Time</label>
                        <input type="time" id="sch_ret_arr_time" class="w-full px-3 py-1.5 bg-white border border-slate-300 rounded-lg text-xs">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Return Fare / Seat (₹)</label>
                        <input type="number" step="0.01" id="sch_ret_fare" class="w-full px-3 py-1.5 bg-white border border-slate-300 rounded-lg text-xs">
                    </div>
                </div>
            </div>

            <div class="flex justify-end gap-2 pt-3 border-t border-slate-200">
                <button type="button" class="close-dr-modal px-4 py-1.5 bg-slate-200 hover:bg-slate-300 text-slate-700 rounded-lg text-xs font-semibold">Cancel</button>
                <button type="submit" id="btnSaveSchedule" class="px-4 py-1.5 bg-blue-600 hover:bg-blue-700 text-white rounded-lg text-xs font-semibold">Save &amp; Generate Trips</button>
            </div>
        </form>
    </div>
</div>

{{-- ================= 3. TRIP DETAILS & MANAGEMENT LARGE MODAL ================= --}}
<div id="modalTripDetails" class="fixed inset-0 bg-slate-900/60 hidden items-center justify-center z-50 p-3 overflow-y-auto">
    <div class="bg-white w-full max-w-6xl rounded-xl shadow-2xl border border-slate-200 overflow-hidden my-auto max-h-[94vh] flex flex-col">
        <div class="px-5 py-3.5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2 bg-slate-50">
            <div>
                <h3 class="text-sm font-bold text-slate-800">Trip Details — <span id="td_title" class="text-blue-600">TRP-0001</span></h3>
                <p id="td_subtitle" class="text-xs text-slate-500"></p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @can('daily_rides_book_seats')
                <button type="button" id="td_book_seat_btn" class="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-xs font-semibold">
                    <i class="fas fa-ticket-alt mr-1"></i> Book Seat on Trip
                </button>
                @endcan
                <button type="button" class="close-dr-modal text-slate-400 hover:text-slate-700 text-lg px-2">&times;</button>
            </div>
        </div>

        <div class="p-5 overflow-y-auto space-y-4 text-[13px]">
            {{-- Summary Strip --}}
            <div id="td_info_strip" class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-6 gap-2.5"></div>

            {{-- Internal Sub-Tabs inside Trip Details --}}
            <div class="border-b border-slate-200 flex gap-3 text-xs font-semibold">
                <button type="button" class="td-subtab px-3 py-2 border-b-2 border-blue-600 text-blue-600" data-sub="overview">Seat Layout &amp; Overview</button>
                <button type="button" class="td-subtab px-3 py-2 border-b-2 border-transparent text-slate-600" data-sub="passengers">Passenger List &amp; Boarding</button>
                @can('daily_rides_manage_trips')
                <button type="button" class="td-subtab px-3 py-2 border-b-2 border-transparent text-slate-600" data-sub="modify">Edit Trip / Replace Vehicle</button>
                @endcan
            </div>

            {{-- Subtab 1: Seat Map + Quick Bookings --}}
            <div id="td-sub-overview" class="td-subpane grid grid-cols-1 lg:grid-cols-12 gap-4">
                <div class="lg:col-span-5 bg-slate-50 border border-slate-200 rounded-xl p-4">
                    <h4 class="text-xs font-bold uppercase text-slate-700 mb-3">Live Vehicle Seat Layout</h4>
                    <div id="td_seat_map" class="bg-white border border-slate-200 rounded-xl p-3 space-y-2 max-w-xs mx-auto"></div>
                    <div class="mt-3 pt-2 border-t border-slate-200 flex flex-wrap justify-center gap-2.5 text-[11px] text-slate-600">
                        <span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 rounded bg-emerald-500"></span> Available</span>
                        <span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 rounded bg-slate-400"></span> Booked</span>
                        <span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 rounded bg-amber-500"></span> Held</span>
                        <span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 rounded bg-slate-700"></span> Disabled</span>
                    </div>
                </div>
                <div class="lg:col-span-7 space-y-3">
                    <div class="border border-slate-200 rounded-xl overflow-hidden">
                        <div class="px-3.5 py-2.5 bg-slate-50 border-b border-slate-200 font-bold text-xs uppercase text-slate-700">Trip Bookings &amp; Revenue</div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-xs">
                                <thead class="bg-slate-50/70 border-b border-slate-200 text-slate-500">
                                    <tr><th class="px-3 py-2">Booking ID</th><th class="px-3 py-2">Customer</th><th class="px-3 py-2">Seats</th><th class="px-3 py-2">Fare</th><th class="px-3 py-2">Payment</th><th class="px-3 py-2">Status</th></tr>
                                </thead>
                                <tbody id="td_bookings_tbody" class="divide-y divide-slate-100"></tbody>
                            </table>
                        </div>
                    </div>
                    <div id="td_route_map_wrap" class="border border-slate-200 rounded-xl overflow-hidden hidden">
                        <div class="px-3.5 py-2 bg-slate-50 border-b border-slate-200 flex items-center justify-between text-xs font-bold uppercase text-slate-700">
                            <span><i class="fas fa-route text-blue-600 mr-1"></i>Route Map &amp; Stops</span>
                            <span id="td_route_map_meta" class="font-normal text-[11px] text-slate-500 normal-case"></span>
                        </div>
                        <div id="td_route_map" class="w-full h-44 bg-slate-100"></div>
                    </div>
                </div>
            </div>

            {{-- Subtab 2: Passenger Manifest & Boarding --}}
            <div id="td-sub-passengers" class="td-subpane hidden space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h4 class="text-xs font-bold uppercase text-slate-700">Passenger Manifest</h4>
                    <div class="flex gap-2">
                        <a id="td_btn_print_pax" target="_blank" class="px-3 py-1 bg-slate-700 hover:bg-slate-800 text-white rounded text-xs font-semibold"><i class="fas fa-print mr-1"></i> Print</a>
                        <a id="td_btn_pdf_pax" class="px-3 py-1 bg-red-600 hover:bg-red-700 text-white rounded text-xs font-semibold"><i class="fas fa-file-pdf mr-1"></i> PDF</a>
                        <a id="td_btn_excel_pax" class="px-3 py-1 bg-emerald-600 hover:bg-emerald-700 text-white rounded text-xs font-semibold"><i class="fas fa-file-excel mr-1"></i> Excel</a>
                    </div>
                </div>
                <div class="overflow-x-auto border border-slate-200 rounded-lg">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 border-b border-slate-200 text-slate-600 uppercase text-[11px]">
                            <tr>
                                <th class="px-3 py-2">Seat</th>
                                <th class="px-3 py-2">Passenger Name</th>
                                <th class="px-3 py-2">Mobile</th>
                                <th class="px-3 py-2">Pickup Point</th>
                                <th class="px-3 py-2">Drop Point</th>
                                <th class="px-3 py-2">Payment</th>
                                <th class="px-3 py-2">Boarding Status</th>
                            </tr>
                        </thead>
                        <tbody id="td_passengers_tbody" class="divide-y divide-slate-100 bg-white"></tbody>
                    </table>
                </div>
            </div>

            {{-- Subtab 3: Modify Trip / Replace Vehicle / Change Driver --}}
            <div id="td-sub-modify" class="td-subpane hidden space-y-3">
                <form id="formModifyTrip" class="bg-slate-50 border border-slate-200 rounded-xl p-4 space-y-3">
                    <input type="hidden" id="mt_trip_id">
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 mb-1">Physical Vehicle</label>
                            <select id="mt_vehicle_id" class="w-full px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs">
                                @foreach($vehicles as $v)
                                <option value="{{ $v->id }}">{{ $v->registration_number }} — {{ $v->car?->car_name }} ({{ $v->bookable_passenger_capacity }} pax)</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 mb-1">Assigned Driver</label>
                            <select id="mt_driver_id" class="w-full px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs">
                                <option value="">-- Unassigned --</option>
                                @foreach($drivers as $d)
                                <option value="{{ $d->id }}">{{ $d->name }} ({{ $d->mobile }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 mb-1">Trip Status</label>
                            <select id="mt_status" class="w-full px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs">
                                <option value="scheduled">Scheduled</option>
                                <option value="ready_for_departure">Ready for Departure</option>
                                <option value="in_transit">In Transit</option>
                                <option value="completed">Completed</option>
                                <option value="cancelled">Cancelled</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 mb-1">Departure Time</label>
                            <input type="time" id="mt_dep_time" class="w-full px-3 py-1.5 bg-white border border-slate-300 rounded-lg text-xs">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 mb-1">Arrival Time</label>
                            <input type="time" id="mt_arr_time" class="w-full px-3 py-1.5 bg-white border border-slate-300 rounded-lg text-xs">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 mb-1">Fare / Seat (₹)</label>
                            <input type="number" step="0.01" id="mt_fare" class="w-full px-3 py-1.5 bg-white border border-slate-300 rounded-lg text-xs">
                        </div>
                        <div class="sm:col-span-3">
                            <label class="block text-xs font-semibold text-slate-600 mb-1">Modification Reason / Audit Note</label>
                            <input type="text" id="mt_reason" placeholder="e.g. Vehicle breakdown replacement / driver swap"
                                class="w-full px-3 py-1.5 bg-white border border-slate-300 rounded-lg text-xs">
                        </div>
                    </div>

                    <div id="mt_affected_preview" class="hidden bg-amber-50 border border-amber-200 rounded-lg p-3 text-xs"></div>

                    <div class="flex justify-end gap-2">
                        <button type="button" id="btnPreviewAffected" class="px-3.5 py-1.5 bg-amber-500 hover:bg-amber-600 text-white rounded-lg text-xs font-semibold">Check Affected Passengers</button>
                        <button type="submit" class="px-4 py-1.5 bg-blue-600 hover:bg-blue-700 text-white rounded-lg text-xs font-semibold">Save Trip Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

{{-- ================= 4. MULTI-STEP ADMIN SEAT BOOKING MODAL ================= --}}
<div id="modalBookSeat" class="fixed inset-0 bg-slate-900/60 hidden items-center justify-center z-50 p-3 overflow-y-auto">
    <div class="bg-white w-full max-w-5xl rounded-xl shadow-2xl border border-slate-200 overflow-hidden my-auto max-h-[94vh] flex flex-col">
        <div class="px-5 py-3.5 border-b border-slate-200 flex items-center justify-between bg-slate-50">
            <div>
                <h3 class="text-sm font-bold text-slate-800">Admin Seat Booking</h3>
                <p class="text-xs text-slate-500">Select route, journey date, trip timing, seats, customer &amp; passengers, and payment method.</p>
            </div>
            <button type="button" class="close-dr-modal text-slate-400 hover:text-slate-700 text-lg">&times;</button>
        </div>

        <div class="p-5 overflow-y-auto space-y-4 text-[13px]">
            {{-- Step 1-3: Route, Date, Trip --}}
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 bg-slate-50 p-3.5 rounded-xl border border-slate-200">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">1. Select Route <span class="text-red-500">*</span></label>
                    <select id="bk_route_id" class="w-full px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs"></select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">2. Journey Date <span class="text-red-500">*</span></label>
                    <input type="date" id="bk_date" value="{{ now(config('daily_rides.timezone', 'Asia/Kolkata'))->format('Y-m-d') }}"
                        class="w-full px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">3. Trip Timing <span class="text-red-500">*</span></label>
                    <select id="bk_trip_id" class="w-full px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs">
                        <option value="">-- Select Trip Timing --</option>
                    </select>
                </div>
            </div>

            <div id="bk_workspace" class="hidden grid grid-cols-1 lg:grid-cols-12 gap-4">
                {{-- Step 4-5: Vehicle Info & Seat Selection --}}
                <div class="lg:col-span-5 bg-slate-50 border border-slate-200 rounded-xl p-4 space-y-3">
                    <div id="bk_vehicle_info" class="text-xs bg-white border border-slate-200 rounded-lg p-2.5"></div>
                    <div class="flex items-center justify-between">
                        <h4 class="text-xs font-bold uppercase text-slate-700">4–5. Click Seats to Select</h4>
                        <button type="button" id="bk_hold_btn" class="px-2.5 py-1 bg-amber-500 hover:bg-amber-600 text-white rounded text-[11px] font-semibold">Hold Selected (5m)</button>
                    </div>
                    <div id="bk_seat_map" class="bg-white border border-slate-200 rounded-xl p-3 space-y-2 max-w-xs mx-auto"></div>
                    <div id="bk_hold_banner" class="hidden text-[11px] bg-amber-50 border border-amber-200 text-amber-800 rounded-lg px-2.5 py-1.5 font-semibold"></div>
                    <div class="flex flex-wrap justify-center gap-2.5 text-[11px] text-slate-600">
                        <span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 rounded bg-emerald-500"></span> Available</span>
                        <span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 rounded bg-blue-600"></span> Selected</span>
                        <span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 rounded bg-slate-400"></span> Booked</span>
                        <span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 rounded bg-amber-500"></span> Held</span>
                        <span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 rounded bg-slate-700"></span> Disabled</span>
                    </div>
                </div>

                {{-- Step 6-10: Customer, Passengers, Stops, Payment, Confirm --}}
                <div class="lg:col-span-7 space-y-3">
                    <div class="border border-slate-200 rounded-xl p-3.5 space-y-2.5">
                        <div class="flex items-center justify-between">
                            <h4 class="text-xs font-bold uppercase text-slate-700">6. Customer Lookup / Details</h4>
                            <span class="text-[11px] text-slate-400">Reuses existing customer DB</span>
                        </div>
                        <div class="flex gap-2">
                            <input type="text" id="bk_cust_search" placeholder="Search existing customer by mobile or name..."
                                class="flex-1 px-3 py-1.5 border border-slate-300 rounded-lg text-xs">
                            <button type="button" id="bk_cust_search_btn" class="px-3 py-1.5 bg-slate-800 text-white rounded-lg text-xs font-semibold">Search</button>
                        </div>
                        <div id="bk_cust_results" class="hidden bg-slate-50 border border-slate-200 rounded-lg divide-y max-h-28 overflow-y-auto text-xs"></div>
                        <input type="hidden" id="bk_customer_id">
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-600 mb-0.5">Customer Name *</label>
                                <input type="text" id="bk_cust_name" class="w-full px-2.5 py-1.5 border border-slate-300 rounded-lg text-xs">
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-600 mb-0.5">Mobile Number *</label>
                                <input type="text" id="bk_cust_mobile" class="w-full px-2.5 py-1.5 border border-slate-300 rounded-lg text-xs">
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-600 mb-0.5">Booking Source</label>
                                <select id="bk_source" class="w-full px-2.5 py-1.5 border border-slate-300 rounded-lg text-xs">
                                    <option value="counter">Counter</option>
                                    <option value="phone">Phone</option>
                                    <option value="admin">Admin</option>
                                    <option value="website">Website</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="border border-slate-200 rounded-xl p-3.5 space-y-2.5">
                        <h4 class="text-xs font-bold uppercase text-slate-700">7. Pickup &amp; Drop Points + Passengers</h4>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-600 mb-0.5">Pickup Point</label>
                                <select id="bk_pickup_stop" class="w-full px-2.5 py-1.5 border border-slate-300 rounded-lg text-xs"></select>
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-600 mb-0.5">Drop Point</label>
                                <select id="bk_drop_stop" class="w-full px-2.5 py-1.5 border border-slate-300 rounded-lg text-xs"></select>
                            </div>
                        </div>
                        <div id="bk_passengers_wrap" class="space-y-2 max-h-48 overflow-y-auto">
                            <p class="text-xs text-slate-400">Select seats from the layout on the left to enter passenger details.</p>
                        </div>
                    </div>

                    <div class="border border-slate-200 rounded-xl p-3.5 bg-slate-50 space-y-2.5">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <span class="text-xs text-slate-500">Selected Seats:</span>
                                <strong id="bk_summary_seats" class="text-slate-900 ml-1">None</strong>
                            </div>
                            <div class="text-base font-bold text-blue-700">
                                Total Fare: ₹<span id="bk_summary_fare">0.00</span>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-600 mb-0.5">9. Payment Method</label>
                                <select id="bk_payment_method" class="w-full px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs">
                                    <option value="cash">Cash</option>
                                    <option value="upi">UPI</option>
                                    <option value="online">Online Payment</option>
                                    <option value="pay_at_boarding">Pay at Boarding</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-600 mb-0.5">Payment Status</label>
                                <select id="bk_payment_status" class="w-full px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs">
                                    <option value="paid">Paid Now</option>
                                    <option value="pending">Pending / Collect Later</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-600 mb-0.5">Transaction Ref (Optional)</label>
                                <input type="text" id="bk_tx_id" placeholder="UPI / Ref #" class="w-full px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs">
                            </div>
                        </div>
                        <div class="flex justify-end pt-1">
                            <button type="button" id="bk_confirm_btn"
                                class="px-5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-xs font-bold shadow-xs">
                                <i class="fas fa-check-circle mr-1"></i> 10. Confirm Booking &amp; Generate Ticket
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- ================= 5. BOOKING VIEW / PAYMENT / REFUND / CHANGE SEAT MODAL ================= --}}
<div id="modalBookingDetail" class="fixed inset-0 bg-slate-900/60 hidden items-center justify-center z-50 p-3 overflow-y-auto">
    <div class="bg-white w-full max-w-3xl rounded-xl shadow-2xl border border-slate-200 overflow-hidden my-auto max-h-[92vh] flex flex-col">
        <div class="px-5 py-3.5 border-b border-slate-200 flex items-center justify-between bg-slate-50">
            <h3 class="text-sm font-bold text-slate-800">Booking Details — <span id="bd_number" class="text-blue-600"></span></h3>
            <button type="button" class="close-dr-modal text-slate-400 hover:text-slate-700 text-lg">&times;</button>
        </div>
        <div id="bd_body" class="p-5 overflow-y-auto space-y-4 text-[13px]"></div>
    </div>
</div>
