@extends('layouts.app')

@section('content')
{{-- Global Top Processing Bar --}}
<div id="sbdGlobalBarWrap" class="fixed top-0 left-0 right-0 z-[10000] h-1 bg-transparent pointer-events-none hidden">
    <div id="sbdGlobalBarFill" class="h-full bg-gradient-to-r from-blue-600 via-indigo-500 to-emerald-500 transition-all duration-300" style="width: 0%;"></div>
</div>
<div class="space-y-5 text-[13px] text-slate-700">
    {{-- Header + Top-Right Primary Action Buttons --}}
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-bold text-slate-900">Daily Ride Management</h1>
            <p class="text-xs text-slate-500 mt-0.5">Manage fixed daily routes, recurring schedules, physical vehicle seat maps, and individual seat bookings.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @can('daily_rides_manage_routes')
            <button type="button" id="btnOpenAddRoute"
                class="px-3.5 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg text-xs font-semibold shadow-xs transition flex items-center gap-1.5">
                <i class="fas fa-plus"></i> Add Route
            </button>
            @endcan
            @can('daily_rides_manage_schedules')
            <button type="button" id="btnOpenCreateSchedule"
                class="px-3.5 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg text-xs font-semibold shadow-xs transition flex items-center gap-1.5">
                <i class="fas fa-calendar-plus"></i> Create Schedule
            </button>
            @endcan
            @can('daily_rides_book_seats')
            <button type="button" id="btnOpenBookSeat"
                class="px-3.5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-xs font-semibold shadow-xs transition flex items-center gap-1.5">
                <i class="fas fa-ticket-alt"></i> Book Seat
            </button>
            @endcan
        </div>
    </div>

    {{-- 5 Compact Summary Cards (Live DB Figures) --}}
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3">
        <div class="bg-white border border-slate-200 rounded-xl p-3.5 shadow-2xs">
            <div class="text-[11px] font-semibold text-slate-500 uppercase tracking-wide">Today's Total Trips</div>
            <div id="stat_today_trips" class="text-xl font-bold text-slate-900 mt-1">{{ $stats['today_total_trips'] }}</div>
        </div>
        <div class="bg-white border border-slate-200 rounded-xl p-3.5 shadow-2xs">
            <div class="text-[11px] font-semibold text-slate-500 uppercase tracking-wide">Upcoming Trips</div>
            <div id="stat_upcoming_trips" class="text-xl font-bold text-blue-600 mt-1">{{ $stats['upcoming_trips'] }}</div>
        </div>
        <div class="bg-white border border-slate-200 rounded-xl p-3.5 shadow-2xs">
            <div class="text-[11px] font-semibold text-slate-500 uppercase tracking-wide">Booked Seats</div>
            <div id="stat_booked_seats" class="text-xl font-bold text-slate-900 mt-1">{{ $stats['booked_seats'] }}</div>
        </div>
        <div class="bg-white border border-slate-200 rounded-xl p-3.5 shadow-2xs">
            <div class="text-[11px] font-semibold text-slate-500 uppercase tracking-wide">Available Seats</div>
            <div id="stat_available_seats" class="text-xl font-bold text-emerald-600 mt-1">{{ $stats['available_seats'] }}</div>
        </div>
        <div class="bg-white border border-slate-200 rounded-xl p-3.5 shadow-2xs col-span-2 sm:col-span-1">
            <div class="text-[11px] font-semibold text-slate-500 uppercase tracking-wide">Today's Revenue</div>
            <div id="stat_today_revenue" class="text-xl font-bold text-emerald-700 mt-1">₹{{ number_format($stats['today_revenue'], 2) }}</div>
        </div>
    </div>

    {{-- Internal Navigation Tabs --}}
    <div class="bg-white border border-slate-200 rounded-xl shadow-2xs overflow-hidden">
        <div class="border-b border-slate-200 px-4 pt-2 flex flex-wrap gap-1 bg-slate-50/70 overflow-x-auto" id="drTabsNav">
            <button type="button" data-tab="trips" class="dr-tab-btn px-4 py-2.5 text-[13px] font-semibold border-b-2 border-blue-600 text-blue-600 whitespace-nowrap">
                <i class="fas fa-bus mr-1.5 text-xs"></i> Daily Trips
            </button>
            <button type="button" data-tab="routes" class="dr-tab-btn px-4 py-2.5 text-[13px] font-semibold border-b-2 border-transparent text-slate-600 hover:text-slate-900 whitespace-nowrap">
                <i class="fas fa-map-signs mr-1.5 text-xs"></i> Routes
            </button>
            <button type="button" data-tab="schedules" class="dr-tab-btn px-4 py-2.5 text-[13px] font-semibold border-b-2 border-transparent text-slate-600 hover:text-slate-900 whitespace-nowrap">
                <i class="fas fa-clock mr-1.5 text-xs"></i> Schedules
            </button>
            <button type="button" data-tab="bookings" class="dr-tab-btn px-4 py-2.5 text-[13px] font-semibold border-b-2 border-transparent text-slate-600 hover:text-slate-900 whitespace-nowrap">
                <i class="fas fa-receipt mr-1.5 text-xs"></i> Bookings
            </button>
            <button type="button" data-tab="calendar" class="dr-tab-btn px-4 py-2.5 text-[13px] font-semibold border-b-2 border-transparent text-slate-600 hover:text-slate-900 whitespace-nowrap">
                <i class="fas fa-calendar-week mr-1.5 text-xs"></i> Calendar
            </button>
            @can('daily_rides_view_reports')
            <button type="button" data-tab="reports" class="dr-tab-btn px-4 py-2.5 text-[13px] font-semibold border-b-2 border-transparent text-slate-600 hover:text-slate-900 whitespace-nowrap">
                <i class="fas fa-chart-bar mr-1.5 text-xs"></i> Reports
            </button>
            @endcan
        </div>

        {{-- ================= TAB 1: DAILY TRIPS ================= --}}
        <div id="tab-trips" class="dr-tab-pane p-4 space-y-4">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-2.5 items-end bg-slate-50 p-3 rounded-lg border border-slate-200">
                <div>
                    <label class="block text-[11px] font-semibold text-slate-500 mb-1">Journey Date</label>
                    <input type="date" id="flt_trip_date" value="{{ now(config('daily_rides.timezone', 'Asia/Kolkata'))->format('Y-m-d') }}"
                        class="w-full px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs">
                </div>
                <div>
                    <label class="block text-[11px] font-semibold text-slate-500 mb-1">Route</label>
                    <select id="flt_trip_route" class="w-full px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs">
                        <option value="">All Routes</option>
                        @foreach($routes as $r)
                        <option value="{{ $r->id }}">{{ $r->route_code }} — {{ $r->route_name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-semibold text-slate-500 mb-1">Vehicle</label>
                    <select id="flt_trip_vehicle" class="w-full px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs">
                        <option value="">All Vehicles</option>
                        @foreach($vehicles as $v)
                        <option value="{{ $v->id }}">{{ $v->registration_number }} ({{ $v->car?->car_name }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-semibold text-slate-500 mb-1">Driver</label>
                    <select id="flt_trip_driver" class="w-full px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs">
                        <option value="">All Drivers</option>
                        @foreach($drivers as $d)
                        <option value="{{ $d->id }}">{{ $d->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-semibold text-slate-500 mb-1">Trip Status</label>
                    <select id="flt_trip_status" class="w-full px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs">
                        <option value="">All Statuses</option>
                        <option value="scheduled">Scheduled</option>
                        <option value="ready_for_departure">Ready for Departure</option>
                        <option value="in_transit">In Transit</option>
                        <option value="completed">Completed</option>
                        <option value="cancelled">Cancelled</option>
                    </select>
                </div>
                <div class="flex gap-1.5">
                    <button type="button" id="btnFilterTrips" class="flex-1 px-3 py-1.5 bg-blue-600 hover:bg-blue-700 text-white rounded-lg text-xs font-semibold">Filter</button>
                    <button type="button" id="btnClearTripFilters" class="px-2.5 py-1.5 bg-white border border-slate-300 hover:bg-slate-100 text-slate-700 rounded-lg text-xs font-semibold">All</button>
                    @can('daily_rides_manage_schedules')
                    <button type="button" id="btnSyncTrips" title="Run 30-day Trip Generator" class="px-2.5 py-1.5 bg-slate-800 hover:bg-slate-900 text-white rounded-lg text-xs font-semibold"><i class="fas fa-sync-alt"></i></button>
                    @endcan
                </div>
            </div>

            <div class="overflow-x-auto border border-slate-200 rounded-lg">
                <table class="w-full text-left border-collapse">
                    <thead class="bg-slate-50 border-b border-slate-200 text-[11px] uppercase text-slate-600 font-semibold">
                        <tr>
                            <th class="px-3 py-2.5">Trip ID</th>
                            <th class="px-3 py-2.5">Route</th>
                            <th class="px-3 py-2.5">Journey Date</th>
                            <th class="px-3 py-2.5">Vehicle No.</th>
                            <th class="px-3 py-2.5">Departure</th>
                            <th class="px-3 py-2.5">Arrival</th>
                            <th class="px-3 py-2.5 text-center">Total</th>
                            <th class="px-3 py-2.5 text-center">Booked</th>
                            <th class="px-3 py-2.5 text-center">Available</th>
                            <th class="px-3 py-2.5 text-right">Revenue</th>
                            <th class="px-3 py-2.5">Status</th>
                            <th class="px-3 py-2.5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="tbodyTrips" class="divide-y divide-slate-100 bg-white text-[13px]">
                        <tr><td colspan="12" class="px-4 py-8 text-center text-slate-400">Loading daily trips...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>

        {{-- ================= TAB 2: ROUTES ================= --}}
        <div id="tab-routes" class="dr-tab-pane hidden p-4 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2 bg-slate-50 p-3 rounded-lg border border-slate-200">
                <div class="flex flex-wrap items-center gap-2">
                    <input type="text" id="flt_route_search" placeholder="Search route code, name, city..."
                        class="px-3 py-1.5 bg-white border border-slate-300 rounded-lg text-xs w-64">
                    <select id="flt_route_status" class="px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs">
                        <option value="">All Status</option>
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>
                    <button type="button" id="btnFilterRoutes" class="px-3 py-1.5 bg-blue-600 hover:bg-blue-700 text-white rounded-lg text-xs font-semibold">Search</button>
                </div>
                @can('daily_rides_manage_routes')
                <button type="button" onclick="$('#btnOpenAddRoute').click()" class="px-3 py-1.5 bg-blue-600 hover:bg-blue-700 text-white rounded-lg text-xs font-semibold">
                    <i class="fas fa-plus mr-1"></i> Add Route
                </button>
                @endcan
            </div>

            <div class="overflow-x-auto border border-slate-200 rounded-lg">
                <table class="w-full text-left border-collapse">
                    <thead class="bg-slate-50 border-b border-slate-200 text-[11px] uppercase text-slate-600 font-semibold">
                        <tr>
                            <th class="px-3 py-2.5">#</th>
                            <th class="px-3 py-2.5">Route Code</th>
                            <th class="px-3 py-2.5">Route Name</th>
                            <th class="px-3 py-2.5">From Location</th>
                            <th class="px-3 py-2.5">To Location</th>
                            <th class="px-3 py-2.5 text-center">Stops</th>
                            <th class="px-3 py-2.5">Distance</th>
                            <th class="px-3 py-2.5">Duration</th>
                            <th class="px-3 py-2.5">Default Fare</th>
                            <th class="px-3 py-2.5">Status</th>
                            <th class="px-3 py-2.5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="tbodyRoutes" class="divide-y divide-slate-100 bg-white text-[13px]"></tbody>
                </table>
            </div>
        </div>

        {{-- ================= TAB 3: SCHEDULES ================= --}}
        <div id="tab-schedules" class="dr-tab-pane hidden p-4 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2 bg-slate-50 p-3 rounded-lg border border-slate-200">
                <div class="flex flex-wrap items-center gap-2">
                    <select id="flt_sched_route" class="px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs">
                        <option value="">All Routes</option>
                        @foreach($routes as $r)
                        <option value="{{ $r->id }}">{{ $r->route_code }} — {{ $r->route_name }}</option>
                        @endforeach
                    </select>
                    <select id="flt_sched_status" class="px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs">
                        <option value="">All Status</option>
                        <option value="active">Active</option>
                        <option value="paused">Paused</option>
                        <option value="inactive">Inactive</option>
                    </select>
                    <button type="button" id="btnFilterSchedules" class="px-3 py-1.5 bg-blue-600 hover:bg-blue-700 text-white rounded-lg text-xs font-semibold">Filter</button>
                </div>
                @can('daily_rides_manage_schedules')
                <button type="button" onclick="$('#btnOpenCreateSchedule').click()" class="px-3 py-1.5 bg-blue-600 hover:bg-blue-700 text-white rounded-lg text-xs font-semibold">
                    <i class="fas fa-plus mr-1"></i> Create Schedule
                </button>
                @endcan
            </div>

            <div class="overflow-x-auto border border-slate-200 rounded-lg">
                <table class="w-full text-left border-collapse">
                    <thead class="bg-slate-50 border-b border-slate-200 text-[11px] uppercase text-slate-600 font-semibold">
                        <tr>
                            <th class="px-3 py-2.5">Code</th>
                            <th class="px-3 py-2.5">Schedule Name</th>
                            <th class="px-3 py-2.5">Route</th>
                            <th class="px-3 py-2.5">Vehicle / Driver</th>
                            <th class="px-3 py-2.5">Timing</th>
                            <th class="px-3 py-2.5">Frequency &amp; Window</th>
                            <th class="px-3 py-2.5">Fare / Cap</th>
                            <th class="px-3 py-2.5 text-center">Trips</th>
                            <th class="px-3 py-2.5">Status</th>
                            <th class="px-3 py-2.5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="tbodySchedules" class="divide-y divide-slate-100 bg-white text-[13px]"></tbody>
                </table>
            </div>
        </div>

        {{-- ================= TAB 4: BOOKINGS ================= --}}
        <div id="tab-bookings" class="dr-tab-pane hidden p-4 space-y-4">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-2.5 items-end bg-slate-50 p-3 rounded-lg border border-slate-200">
                <div>
                    <label class="block text-[11px] font-semibold text-slate-500 mb-1">Search</label>
                    <input type="text" id="flt_bkg_search" placeholder="Booking ID, name, mobile"
                        class="w-full px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs">
                </div>
                <div>
                    <label class="block text-[11px] font-semibold text-slate-500 mb-1">Journey Date</label>
                    <input type="date" id="flt_bkg_date" class="w-full px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs">
                </div>
                <div>
                    <label class="block text-[11px] font-semibold text-slate-500 mb-1">Route</label>
                    <select id="flt_bkg_route" class="w-full px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs">
                        <option value="">All Routes</option>
                        @foreach($routes as $r)
                        <option value="{{ $r->id }}">{{ $r->route_code }} — {{ $r->route_name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-semibold text-slate-500 mb-1">Booking Status</label>
                    <select id="flt_bkg_status" class="w-full px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs">
                        <option value="">All</option>
                        <option value="pending">Pending</option>
                        <option value="confirmed">Confirmed</option>
                        <option value="completed">Completed</option>
                        <option value="cancelled">Cancelled</option>
                        <option value="expired">Expired</option>
                        <option value="no_show">No Show</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-semibold text-slate-500 mb-1">Payment Status</label>
                    <select id="flt_bkg_pay_status" class="w-full px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs">
                        <option value="">All</option>
                        <option value="pending">Pending</option>
                        <option value="paid">Paid</option>
                        <option value="failed">Failed</option>
                        <option value="refunded">Refunded</option>
                        <option value="partially_refunded">Partially Refunded</option>
                    </select>
                </div>
                <div class="flex gap-1.5">
                    <button type="button" id="btnFilterBookings" class="flex-1 px-3 py-1.5 bg-blue-600 hover:bg-blue-700 text-white rounded-lg text-xs font-semibold">Filter</button>
                    <button type="button" id="btnClearBkgFilters" class="px-2.5 py-1.5 bg-white border border-slate-300 hover:bg-slate-100 text-slate-700 rounded-lg text-xs font-semibold">Reset</button>
                </div>
            </div>

            <div class="overflow-x-auto border border-slate-200 rounded-lg">
                <table class="w-full text-left border-collapse">
                    <thead class="bg-slate-50 border-b border-slate-200 text-[11px] uppercase text-slate-600 font-semibold">
                        <tr>
                            <th class="px-3 py-2.5">Booking ID</th>
                            <th class="px-3 py-2.5">Customer</th>
                            <th class="px-3 py-2.5">Mobile</th>
                            <th class="px-3 py-2.5">Route</th>
                            <th class="px-3 py-2.5">Date &amp; Time</th>
                            <th class="px-3 py-2.5">Seats</th>
                            <th class="px-3 py-2.5 text-center">Pax</th>
                            <th class="px-3 py-2.5 text-right">Total Fare</th>
                            <th class="px-3 py-2.5">Source</th>
                            <th class="px-3 py-2.5">Payment</th>
                            <th class="px-3 py-2.5">Status</th>
                            <th class="px-3 py-2.5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="tbodyBookings" class="divide-y divide-slate-100 bg-white text-[13px]"></tbody>
                </table>
            </div>
        </div>

        {{-- ================= TAB 5: WEEKLY CALENDAR ================= --}}
        <div id="tab-calendar" class="dr-tab-pane hidden p-4 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2 bg-slate-50 p-3 rounded-lg border border-slate-200">
                <div class="flex flex-wrap items-center gap-1.5">
                    <button type="button" id="btnCalPrev" class="px-2.5 py-1.5 bg-white border border-slate-300 hover:bg-slate-100 rounded-lg text-xs font-semibold">&laquo; Prev Week</button>
                    <button type="button" id="btnCalToday" class="px-2.5 py-1.5 bg-blue-600 hover:bg-blue-700 text-white rounded-lg text-xs font-semibold">Today</button>
                    <button type="button" id="btnCalNext" class="px-2.5 py-1.5 bg-white border border-slate-300 hover:bg-slate-100 rounded-lg text-xs font-semibold">Next Week &raquo;</button>
                    <input type="date" id="flt_cal_date" value="{{ now(config('daily_rides.timezone', 'Asia/Kolkata'))->format('Y-m-d') }}"
                        class="px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs ml-1">
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <select id="flt_cal_route" class="px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs">
                        <option value="">All Routes</option>
                        @foreach($routes as $r)
                        <option value="{{ $r->id }}">{{ $r->route_code }} — {{ $r->route_name }}</option>
                        @endforeach
                    </select>
                    <select id="flt_cal_vehicle" class="px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs">
                        <option value="">All Vehicles</option>
                        @foreach($vehicles as $v)
                        <option value="{{ $v->id }}">{{ $v->registration_number }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div id="calendarGridWrap" class="overflow-x-auto border border-slate-200 rounded-lg bg-white"></div>
        </div>

        {{-- ================= TAB 6: REPORTS ================= --}}
        @can('daily_rides_view_reports')
        <div id="tab-reports" class="dr-tab-pane hidden p-4 space-y-4">
            <div class="flex flex-wrap items-end justify-between gap-3 bg-slate-50 p-3 rounded-lg border border-slate-200">
                <div class="flex flex-wrap items-end gap-2.5">
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-500 mb-1">Start Date</label>
                        <input type="date" id="flt_rep_start" value="{{ now(config('daily_rides.timezone', 'Asia/Kolkata'))->startOfMonth()->format('Y-m-d') }}"
                            class="px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-500 mb-1">End Date</label>
                        <input type="date" id="flt_rep_end" value="{{ now(config('daily_rides.timezone', 'Asia/Kolkata'))->endOfMonth()->format('Y-m-d') }}"
                            class="px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-500 mb-1">Route</label>
                        <select id="flt_rep_route" class="px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs">
                            <option value="">All Routes</option>
                            @foreach($routes as $r)
                            <option value="{{ $r->id }}">{{ $r->route_code }} — {{ $r->route_name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button type="button" id="btnLoadReports" class="px-3.5 py-1.5 bg-blue-600 hover:bg-blue-700 text-white rounded-lg text-xs font-semibold">Apply</button>
                </div>
                <div class="flex gap-2">
                    <button type="button" id="btnExportRepExcel" class="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-xs font-semibold">
                        <i class="fas fa-file-excel mr-1"></i> Export Excel
                    </button>
                    <button type="button" id="btnExportRepPdf" class="px-3 py-1.5 bg-red-600 hover:bg-red-700 text-white rounded-lg text-xs font-semibold">
                        <i class="fas fa-file-pdf mr-1"></i> Export PDF
                    </button>
                </div>
            </div>

            <div id="reportsSummaryGrid" class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3"></div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                <div class="border border-slate-200 rounded-lg overflow-hidden">
                    <div class="px-3.5 py-2.5 bg-slate-50 border-b border-slate-200 font-bold text-xs uppercase text-slate-700">Route-Wise Revenue</div>
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50/70 border-b border-slate-200 text-slate-500">
                            <tr><th class="px-3 py-2">Route</th><th class="px-3 py-2 text-center">Trips</th><th class="px-3 py-2 text-center">Seats</th><th class="px-3 py-2 text-right">Revenue</th></tr>
                        </thead>
                        <tbody id="tbodyRepRoute" class="divide-y divide-slate-100"></tbody>
                    </table>
                </div>

                <div class="border border-slate-200 rounded-lg overflow-hidden">
                    <div class="px-3.5 py-2.5 bg-slate-50 border-b border-slate-200 font-bold text-xs uppercase text-slate-700">Vehicle-Wise Revenue</div>
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50/70 border-b border-slate-200 text-slate-500">
                            <tr><th class="px-3 py-2">Vehicle</th><th class="px-3 py-2">Model</th><th class="px-3 py-2 text-center">Trips</th><th class="px-3 py-2 text-center">Seats</th><th class="px-3 py-2 text-right">Revenue</th></tr>
                        </thead>
                        <tbody id="tbodyRepVehicle" class="divide-y divide-slate-100"></tbody>
                    </table>
                </div>
            </div>
        </div>
        @endcan
    </div>
</div>

@include('dailyRides.partials.modals')
@endsection

@section('scripts')
@include('dailyRides.partials.scripts')
@endsection
