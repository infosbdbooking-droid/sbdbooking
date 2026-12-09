{{-- Physical Vehicles & Dynamic Seat Layout Builder Modals (reused in Car Fleet) --}}
<div id="sbdFleetBarWrap" class="fixed top-0 left-0 right-0 z-[10000] h-1 bg-transparent pointer-events-none hidden">
    <div id="sbdFleetBarFill" class="h-full bg-gradient-to-r from-blue-600 via-indigo-500 to-emerald-500 transition-all duration-300" style="width: 0%;"></div>
</div>
<div id="fleetVehiclesModal" class="fixed inset-0 bg-slate-900/60 hidden items-center justify-center z-50 p-3 sm:p-5 overflow-y-auto">
    <div class="bg-white w-full max-w-5xl rounded-xl shadow-xl border border-slate-200 overflow-hidden my-auto max-h-[92vh] flex flex-col">
        <div class="px-5 py-3.5 border-b border-slate-200 flex items-center justify-between bg-slate-50">
            <div>
                <h3 class="text-sm font-bold text-slate-800">
                    Physical Vehicles &amp; Seat Configuration — <span id="fv_car_title" class="text-blue-600">Car Model</span>
                </h3>
                <p class="text-xs text-slate-500">Register physical vehicles against this car model, assign drivers, and configure Daily Rides seat layouts.</p>
            </div>
            <div class="flex items-center gap-2">
                <button type="button" id="fv_open_default_layout"
                    class="px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-xs font-semibold transition">
                    <i class="fas fa-th mr-1"></i> Manage Seat Layout
                </button>
                <button type="button" id="fv_close_modal" class="text-slate-400 hover:text-slate-700 text-lg px-2">&times;</button>
            </div>
        </div>

        <div class="p-5 overflow-y-auto space-y-5 text-[13px]">
            {{-- Add / Edit Physical Vehicle Form --}}
            <form id="fv_form" class="bg-slate-50 border border-slate-200 rounded-xl p-4 space-y-3">
                <input type="hidden" id="fv_id">
                <input type="hidden" id="fv_car_id">

                <div class="flex items-center justify-between">
                    <h4 id="fv_form_title" class="text-xs font-bold uppercase tracking-wider text-slate-700">Register New Physical Vehicle</h4>
                    <button type="button" id="fv_reset_form" class="hidden text-xs text-slate-500 hover:text-slate-800 underline">Cancel Edit</button>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Registration Number <span class="text-red-500">*</span></label>
                        <input type="text" id="fv_reg_no" required placeholder="e.g. MP-18-T-0101"
                            class="w-full px-3 py-1.5 bg-white border border-slate-300 rounded-lg text-xs uppercase focus:ring-2 focus:ring-blue-500">
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Assigned Driver</label>
                        <div class="flex gap-1.5">
                            <select id="fv_driver_id" class="w-full px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs">
                                <option value="">-- Select Driver --</option>
                            </select>
                            <button type="button" id="fv_toggle_new_driver" title="Add New Driver"
                                class="px-2.5 py-1.5 bg-slate-200 hover:bg-slate-300 text-slate-700 rounded-lg text-xs font-bold shrink-0">+</button>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Seat Layout</label>
                        <select id="fv_layout_id" class="w-full px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs"></select>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Status</label>
                        <select id="fv_status" class="w-full px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs">
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Registered Capacity <span class="text-red-500">*</span></label>
                        <input type="number" id="fv_reg_cap" min="2" max="80" required
                            class="w-full px-3 py-1.5 bg-white border border-slate-300 rounded-lg text-xs">
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Driver Seats</label>
                        <input type="number" id="fv_drv_seats" min="1" max="2" value="1"
                            class="w-full px-3 py-1.5 bg-white border border-slate-300 rounded-lg text-xs">
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Bookable Passenger Seats</label>
                        <input type="number" id="fv_pax_cap" min="1" max="79"
                            class="w-full px-3 py-1.5 bg-white border border-slate-300 rounded-lg text-xs">
                    </div>

                    <div class="flex items-end pb-1">
                        <label class="inline-flex items-center gap-2 cursor-pointer text-xs font-semibold text-slate-700">
                            <input type="checkbox" id="fv_daily_enabled" checked class="rounded border-slate-300 text-blue-600">
                            <span>Enable Daily Rides</span>
                        </label>
                    </div>
                </div>

                {{-- Inline New Driver Fields --}}
                <div id="fv_new_driver_box" class="hidden grid grid-cols-1 sm:grid-cols-3 gap-3 pt-2 border-t border-slate-200">
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">New Driver Name</label>
                        <input type="text" id="fv_new_driver_name" placeholder="Driver full name"
                            class="w-full px-3 py-1.5 bg-white border border-slate-300 rounded-lg text-xs">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Driver Mobile</label>
                        <input type="text" id="fv_new_driver_mobile" placeholder="10-digit mobile"
                            class="w-full px-3 py-1.5 bg-white border border-slate-300 rounded-lg text-xs">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">License Number (Optional)</label>
                        <input type="text" id="fv_new_driver_license" placeholder="DL number"
                            class="w-full px-3 py-1.5 bg-white border border-slate-300 rounded-lg text-xs">
                    </div>
                </div>

                <div class="flex justify-end">
                    <button type="submit" id="fv_submit_btn"
                        class="px-4 py-1.5 bg-blue-600 hover:bg-blue-700 text-white rounded-lg text-xs font-semibold transition">
                        <i class="fas fa-save mr-1"></i> Register Vehicle
                    </button>
                </div>
            </form>

            {{-- Physical Vehicles Table --}}
            <div class="border border-slate-200 rounded-xl overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 border-b border-slate-200 text-slate-600 uppercase text-[11px]">
                            <tr>
                                <th class="px-3 py-2.5">Reg. Number</th>
                                <th class="px-3 py-2.5">Driver</th>
                                <th class="px-3 py-2.5">Registered / Bookable</th>
                                <th class="px-3 py-2.5">Seat Layout</th>
                                <th class="px-3 py-2.5">Daily Rides</th>
                                <th class="px-3 py-2.5">Status</th>
                                <th class="px-3 py-2.5 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="fv_table_body" class="divide-y divide-slate-100 bg-white">
                            <tr><td colspan="7" class="px-4 py-6 text-center text-slate-400">Loading vehicles...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Dynamic Seat Layout Builder Modal --}}
<div id="seatLayoutBuilderModal" class="fixed inset-0 bg-slate-900/70 hidden items-center justify-center z-[60] p-3 sm:p-5 overflow-y-auto">
    <div class="bg-white w-full max-w-5xl rounded-xl shadow-2xl border border-slate-200 overflow-hidden my-auto max-h-[94vh] flex flex-col">
        <div class="px-5 py-3.5 border-b border-slate-200 flex items-center justify-between bg-slate-50">
            <div>
                <h3 class="text-sm font-bold text-slate-800">Dynamic Seat Layout Builder</h3>
                <p class="text-xs text-slate-500">Configure rows, seats per row, driver position, aisles, disabled seats, and seat numbers.</p>
            </div>
            <button type="button" id="slb_close" class="text-slate-400 hover:text-slate-700 text-lg px-2">&times;</button>
        </div>

        <div class="p-5 overflow-y-auto space-y-4 text-[13px]">
            <input type="hidden" id="slb_layout_id">
            <input type="hidden" id="slb_car_id">
            <input type="hidden" id="slb_vehicle_id">

            {{-- Controls --}}
            <div class="grid grid-cols-2 sm:grid-cols-6 gap-3 bg-slate-50 p-3.5 rounded-xl border border-slate-200">
                <div class="col-span-2">
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Layout Name</label>
                    <input type="text" id="slb_name" class="w-full px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Rows</label>
                    <input type="number" id="slb_rows" min="1" max="20" class="w-full px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Columns</label>
                    <input type="number" id="slb_cols" min="2" max="8" class="w-full px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Driver Side</label>
                    <select id="slb_driver_pos" class="w-full px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs">
                        <option value="right">Right (RHD)</option>
                        <option value="left">Left (LHD)</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Registered Cap.</label>
                    <input type="number" id="slb_reg_cap" min="2" max="80" class="w-full px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs">
                </div>
            </div>

            {{-- Brush Toolbar + Legend --}}
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-1.5">
                    <span class="text-xs font-bold text-slate-600 mr-1">Click Cell Tool:</span>
                    <button type="button" class="slb-tool px-2.5 py-1 rounded-md text-xs font-semibold bg-emerald-600 text-white" data-tool="seat" data-section="middle">Passenger Seat</button>
                    <button type="button" class="slb-tool px-2.5 py-1 rounded-md text-xs font-semibold bg-slate-100 text-slate-700 border" data-tool="seat" data-section="front">Front</button>
                    <button type="button" class="slb-tool px-2.5 py-1 rounded-md text-xs font-semibold bg-slate-100 text-slate-700 border" data-tool="seat" data-section="rear">Rear</button>
                    <button type="button" class="slb-tool px-2.5 py-1 rounded-md text-xs font-semibold bg-slate-100 text-slate-700 border" data-tool="aisle">Aisle</button>
                    <button type="button" class="slb-tool px-2.5 py-1 rounded-md text-xs font-semibold bg-slate-100 text-slate-700 border" data-tool="empty">Empty Space</button>
                    <button type="button" class="slb-tool px-2.5 py-1 rounded-md text-xs font-semibold bg-slate-100 text-slate-700 border" data-tool="disabled">Disabled</button>
                    <button type="button" class="slb-tool px-2.5 py-1 rounded-md text-xs font-semibold bg-slate-100 text-slate-700 border" data-tool="driver">Driver</button>
                </div>
                <button type="button" id="slb_auto_number" class="px-2.5 py-1 bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-200 rounded-md text-xs font-semibold">
                    Auto-Number Seats
                </button>
            </div>

            {{-- Interactive Grid + Visual Preview --}}
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                <div class="border border-slate-200 rounded-xl p-4 bg-white">
                    <div class="flex items-center justify-between mb-3">
                        <h4 class="text-xs font-bold uppercase tracking-wider text-slate-700">Interactive Layout Editor</h4>
                        <span class="text-[11px] text-slate-500">Click cell to apply tool; edit seat # inline</span>
                    </div>
                    <div id="slb_editor_grid" class="space-y-2 overflow-x-auto pb-2"></div>
                </div>

                <div class="border border-slate-200 rounded-xl p-4 bg-slate-50">
                    <div class="flex items-center justify-between mb-3">
                        <h4 class="text-xs font-bold uppercase tracking-wider text-slate-700">Live Passenger Preview</h4>
                        <div class="text-xs font-semibold text-slate-700">
                            Bookable: <span id="slb_pax_count" class="text-emerald-700 font-bold">0</span> |
                            Disabled: <span id="slb_dis_count" class="text-slate-700 font-bold">0</span>
                        </div>
                    </div>

                    <div id="slb_preview_grid" class="bg-white border border-slate-200 rounded-xl p-4 space-y-2 max-w-sm mx-auto"></div>

                    {{-- Exact Seat Status Color Legend --}}
                    <div class="mt-4 pt-3 border-t border-slate-200 flex flex-wrap justify-center gap-3 text-[11px] font-medium text-slate-600">
                        <span class="inline-flex items-center gap-1"><span class="w-3 h-3 rounded bg-emerald-500 inline-block"></span> Available</span>
                        <span class="inline-flex items-center gap-1"><span class="w-3 h-3 rounded bg-slate-400 inline-block"></span> Booked</span>
                        <span class="inline-flex items-center gap-1"><span class="w-3 h-3 rounded bg-blue-600 inline-block"></span> Selected</span>
                        <span class="inline-flex items-center gap-1"><span class="w-3 h-3 rounded bg-amber-500 inline-block"></span> Held</span>
                        <span class="inline-flex items-center gap-1"><span class="w-3 h-3 rounded bg-slate-700 inline-block"></span> Disabled</span>
                        <span class="inline-flex items-center gap-1"><span class="w-3 h-3 rounded bg-indigo-900 inline-block"></span> Driver (Locked)</span>
                    </div>
                </div>
            </div>

            <div class="flex items-center justify-between pt-2 border-t border-slate-200">
                <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 cursor-pointer">
                    <input type="checkbox" id="slb_is_default" class="rounded border-slate-300 text-blue-600">
                    <span>Set as default layout for this car model</span>
                </label>
                <div class="flex gap-2">
                    <button type="button" id="slb_cancel" class="px-4 py-1.5 bg-slate-200 hover:bg-slate-300 text-slate-700 rounded-lg text-xs font-semibold">Cancel</button>
                    <button type="button" id="slb_save" class="px-4 py-1.5 bg-blue-600 hover:bg-blue-700 text-white rounded-lg text-xs font-semibold">
                        <i class="fas fa-save mr-1"></i> Save Seat Layout
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
window.addEventListener('DOMContentLoaded', function() {
    let fleetAjaxCount = 0;
    let fleetBarTimer = null;
    let fleetLastBtn = null;
    let fleetClickTs = 0;

    function fleetStartBar() {
        clearInterval(fleetBarTimer);
        $('#sbdFleetBarWrap').removeClass('hidden');
        let pct = 22;
        $('#sbdFleetBarFill').css('width', pct + '%');
        fleetBarTimer = setInterval(() => {
            pct = Math.min(90, pct + Math.max(2, (90 - pct) * 0.2));
            $('#sbdFleetBarFill').css('width', pct + '%');
        }, 180);
    }
    function fleetFinishBar() {
        clearInterval(fleetBarTimer);
        $('#sbdFleetBarFill').css('width', '100%');
        setTimeout(() => {
            if (fleetAjaxCount === 0) {
                $('#sbdFleetBarWrap').addClass('hidden');
                $('#sbdFleetBarFill').css('width', '0%');
            }
        }, 220);
    }
    function fleetLockBtn(btn) {
        if (!btn || btn.dataset.sbdSpinning === '1') return () => {};
        btn.dataset.sbdSpinning = '1';
        btn.dataset.sbdOrigHtml = btn.innerHTML;
        btn.dataset.sbdWasDisabled = btn.disabled ? '1' : '0';
        btn.disabled = true;
        btn.classList.add('opacity-75', 'cursor-wait');
        const ic = btn.querySelector('i.fas, i.far, i.fab, i.fa');
        if (ic) ic.className = 'fas fa-spinner fa-spin' + (btn.textContent.trim() ? ' mr-1' : '');
        else btn.insertAdjacentHTML('afterbegin', '<i class="fas fa-spinner fa-spin mr-1"></i>');
        return function() {
            if (!btn || !btn.isConnected) return;
            if (btn.dataset.sbdOrigHtml !== undefined) {
                btn.innerHTML = btn.dataset.sbdOrigHtml;
                delete btn.dataset.sbdOrigHtml;
            }
            btn.disabled = btn.dataset.sbdWasDisabled === '1';
            delete btn.dataset.sbdWasDisabled;
            delete btn.dataset.sbdSpinning;
            btn.classList.remove('opacity-75', 'cursor-wait');
        };
    }

    document.addEventListener('click', function(e) {
        const b = e.target.closest('button');
        if (b && (b.closest('#fleetVehiclesModal') || b.closest('#seatLayoutBuilderModal') || b.classList.contains('manage-vehicles-btn'))) {
            fleetLastBtn = b;
            fleetClickTs = Date.now();
        }
    }, true);
    document.addEventListener('submit', function(e) {
        const sb = e.target?.querySelector('button[type="submit"], input[type="submit"]');
        if (sb && e.target.closest('#fleetVehiclesModal')) {
            fleetLastBtn = sb;
            fleetClickTs = Date.now();
        }
    }, true);
    if (window.jQuery) {
        $(document).ajaxSend(function(evt, jqXHR) {
            fleetAjaxCount++;
            if (fleetAjaxCount === 1) fleetStartBar();
            let b = null;
            if (fleetLastBtn && (Date.now() - fleetClickTs) < 2000 && fleetLastBtn.isConnected) {
                b = fleetLastBtn;
                fleetLastBtn = null;
            }
            const unlock = b ? fleetLockBtn(b) : null;
            jqXHR.always(function() {
                if (unlock) unlock();
                fleetAjaxCount = Math.max(0, fleetAjaxCount - 1);
                if (fleetAjaxCount === 0) fleetFinishBar();
            });
        });
    }

    let activeTool = 'seat';
    let activeSection = 'middle';
    let currentCells = [];
    let currentRows = 3;
    let currentCols = 4;
    let currentCarId = null;

    function loadCarVehicles(carId) {
        currentCarId = carId;
        $('#fv_car_id').val(carId);
        $('#fv_table_body').html('<tr><td colspan="7" class="px-4 py-6 text-center text-slate-400">Loading...</td></tr>');

        $.get('{{ route("car.vehicles.index") }}', { car_id: carId }, function(res) {
            if (!res.success) return;
            if (res.car) {
                $('#fv_car_title').text(res.car.car_name + ' (' + res.car.car_seats + ' seats)');
                if (!$('#fv_id').val()) {
                    $('#fv_reg_cap').val(res.car.car_seats || 5);
                }
            }

            // Drivers dropdown
            let dOpts = '<option value="">-- Select Driver --</option>';
            (res.drivers || []).forEach(d => {
                dOpts += `<option value="${d.id}">${d.name} (${d.mobile})</option>`;
            });
            $('#fv_driver_id').html(dOpts);

            // Layouts dropdown
            let lOpts = '';
            (res.layouts || []).forEach(l => {
                lOpts += `<option value="${l.id}" data-reg="${l.registered_capacity}" data-pax="${l.passenger_capacity}" data-drv="${l.driver_seats}">${l.name} (${l.passenger_capacity} pax)</option>`;
            });
            $('#fv_layout_id').html(lOpts);
            if (!$('#fv_id').val() && res.layouts && res.layouts.length) {
                $('#fv_pax_cap').val(res.layouts[0].passenger_capacity);
                $('#fv_drv_seats').val(res.layouts[0].driver_seats);
            }

            // Table rows
            if (!res.vehicles || !res.vehicles.length) {
                $('#fv_table_body').html('<tr><td colspan="7" class="px-4 py-6 text-center text-slate-400">No physical vehicles registered for this car model yet.</td></tr>');
                return;
            }

            let html = '';
            res.vehicles.forEach(v => {
                const drv = v.driver ? `${v.driver.name}<div class="text-[11px] text-slate-400">${v.driver.mobile}</div>` : '<span class="text-slate-400">Unassigned</span>';
                const layoutName = v.seat_layout ? v.seat_layout.name : 'Default';
                const statusBadge = v.status === 'active'
                    ? '<span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-700 font-semibold text-[11px]">Active</span>'
                    : '<span class="px-2 py-0.5 rounded-full bg-red-100 text-red-700 font-semibold text-[11px]">Inactive</span>';
                const dailyBadge = v.daily_rides_enabled
                    ? '<span class="px-2 py-0.5 rounded-full bg-blue-100 text-blue-700 font-semibold text-[11px]">Enabled</span>'
                    : '<span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-500 font-semibold text-[11px]">Disabled</span>';

                html += `
                    <tr class="hover:bg-slate-50">
                        <td class="px-3 py-2.5 font-bold text-slate-800">${v.registration_number}</td>
                        <td class="px-3 py-2.5">${drv}</td>
                        <td class="px-3 py-2.5">${v.registered_seating_capacity} total / <strong class="text-emerald-700">${v.bookable_passenger_capacity} pax</strong></td>
                        <td class="px-3 py-2.5">${layoutName}</td>
                        <td class="px-3 py-2.5">${dailyBadge}</td>
                        <td class="px-3 py-2.5">${statusBadge}</td>
                        <td class="px-3 py-2.5 text-right space-x-1 whitespace-nowrap">
                            <button type="button" class="fv-layout-btn px-2 py-1 bg-indigo-600 hover:bg-indigo-700 text-white rounded text-[11px] font-semibold" data-vehicle='${JSON.stringify(v)}'>Seat Layout</button>
                            <button type="button" class="fv-edit-btn px-2 py-1 bg-blue-600 hover:bg-blue-700 text-white rounded text-[11px] font-semibold" data-vehicle='${JSON.stringify(v)}'>Edit</button>
                            <button type="button" class="fv-del-btn px-2 py-1 bg-red-600 hover:bg-red-700 text-white rounded text-[11px] font-semibold" data-id="${v.id}">Delete</button>
                        </td>
                    </tr>
                `;
            });
            $('#fv_table_body').html(html);
        });
    }

    function resetVehicleForm() {
        $('#fv_id').val('');
        $('#fv_reg_no').val('');
        $('#fv_driver_id').val('');
        $('#fv_new_driver_box').addClass('hidden');
        $('#fv_new_driver_name, #fv_new_driver_mobile, #fv_new_driver_license').val('');
        $('#fv_status').val('active');
        $('#fv_daily_enabled').prop('checked', true);
        $('#fv_form_title').text('Register New Physical Vehicle');
        $('#fv_submit_btn').html('<i class="fas fa-save mr-1"></i> Register Vehicle');
        $('#fv_reset_form').addClass('hidden');
    }

    window.openFleetVehiclesModal = function(carId) {
        resetVehicleForm();
        $('#fleetVehiclesModal').removeClass('hidden').addClass('flex');
        loadCarVehicles(carId);
    };

    $(document).on('click', '.manage-vehicles-btn', function() {
        window.openFleetVehiclesModal($(this).data('id'));
    });

    $('#fv_close_modal').on('click', () => $('#fleetVehiclesModal').addClass('hidden').removeClass('flex'));
    $('#fv_reset_form').on('click', resetVehicleForm);
    $('#fv_toggle_new_driver').on('click', () => $('#fv_new_driver_box').toggleClass('hidden'));

    $('#fv_layout_id').on('change', function() {
        const opt = $(this).find('option:selected');
        if (opt.data('pax')) {
            $('#fv_pax_cap').val(opt.data('pax'));
            $('#fv_drv_seats').val(opt.data('drv') || 1);
            if (!$('#fv_reg_cap').val()) $('#fv_reg_cap').val(opt.data('reg'));
        }
    });

    $('#fv_form').on('submit', function(e) {
        e.preventDefault();
        const id = $('#fv_id').val();
        const url = id ? `{{ url('panel/car/physical-vehicles') }}/${id}` : '{{ route("car.vehicles.store") }}';
        const payload = {
            _token: '{{ csrf_token() }}',
            _method: id ? 'PUT' : 'POST',
            car_id: $('#fv_car_id').val(),
            registration_number: $('#fv_reg_no').val(),
            driver_id: $('#fv_driver_id').val() || null,
            new_driver_name: $('#fv_new_driver_name').val(),
            new_driver_mobile: $('#fv_new_driver_mobile').val(),
            new_driver_license: $('#fv_new_driver_license').val(),
            seat_layout_id: $('#fv_layout_id').val() || null,
            registered_seating_capacity: $('#fv_reg_cap').val(),
            bookable_passenger_capacity: $('#fv_pax_cap').val(),
            driver_seat_count: $('#fv_drv_seats').val(),
            daily_rides_enabled: $('#fv_daily_enabled').is(':checked') ? 1 : 0,
            status: $('#fv_status').val()
        };

        $.post(url, payload, function(res) {
            if (res.success) {
                $.toastr.success(res.message);
                resetVehicleForm();
                loadCarVehicles(currentCarId);
            } else {
                $.toastr.error(res.message || 'Failed to save vehicle.');
            }
        }).fail(function(xhr) {
            const msg = xhr.responseJSON?.message || Object.values(xhr.responseJSON?.errors || {})[0]?.[0] || 'Validation failed.';
            $.toastr.error(msg);
        });
    });

    $(document).on('click', '.fv-edit-btn', function() {
        const v = $(this).data('vehicle');
        $('#fv_id').val(v.id);
        $('#fv_reg_no').val(v.registration_number);
        $('#fv_driver_id').val(v.driver_id || '');
        $('#fv_layout_id').val(v.seat_layout_id || '');
        $('#fv_reg_cap').val(v.registered_seating_capacity);
        $('#fv_pax_cap').val(v.bookable_passenger_capacity);
        $('#fv_drv_seats').val(v.driver_seat_count);
        $('#fv_status').val(v.status);
        $('#fv_daily_enabled').prop('checked', !!v.daily_rides_enabled);
        $('#fv_form_title').text('Edit Physical Vehicle — ' + v.registration_number);
        $('#fv_submit_btn').html('<i class="fas fa-save mr-1"></i> Update Vehicle');
        $('#fv_reset_form').removeClass('hidden');
    });

    $(document).on('click', '.fv-del-btn', function() {
        const id = $(this).data('id');
        if (!confirm('Remove or deactivate this physical vehicle?')) return;
        $.post(`{{ url('panel/car/physical-vehicles') }}/${id}`, { _token: '{{ csrf_token() }}', _method: 'DELETE' }, function(res) {
            $.toastr.success(res.message);
            loadCarVehicles(currentCarId);
        });
    });

    // ================= DYNAMIC SEAT LAYOUT BUILDER =================
    function rebuildGridDimensions(rows, cols) {
        const map = {};
        currentCells.forEach(c => { map[`${c.row}_${c.col}`] = c; });
        const next = [];
        for (let r = 0; r < rows; r++) {
            for (let c = 0; c < cols; c++) {
                if (map[`${r}_${c}`]) {
                    next.push(map[`${r}_${c}`]);
                } else {
                    next.push({
                        row: r,
                        col: c,
                        type: 'empty',
                        seat_no: '',
                        section: r === 0 ? 'front' : (r === rows - 1 ? 'rear' : 'middle'),
                        is_disabled: false
                    });
                }
            }
        }
        currentRows = rows;
        currentCols = cols;
        currentCells = next;
        renderLayoutBuilder();
    }

    function renderLayoutBuilder() {
        let editorHtml = '';
        let previewHtml = '';
        let paxCount = 0;
        let disCount = 0;

        for (let r = 0; r < currentRows; r++) {
            editorHtml += `<div class="grid gap-1.5" style="grid-template-columns: repeat(${currentCols}, minmax(66px, 1fr))">`;
            previewHtml += `<div class="grid gap-1.5" style="grid-template-columns: repeat(${currentCols}, minmax(44px, 1fr))">`;

            for (let c = 0; c < currentCols; c++) {
                const idx = currentCells.findIndex(x => x.row === r && x.col === c);
                const cell = currentCells[idx];

                let edClass = 'bg-slate-100 border-slate-200 text-slate-400';
                let pvClass = 'bg-transparent border-dashed border-slate-200 text-transparent';
                let pvLabel = '';

                if (cell.type === 'seat') {
                    paxCount++;
                    edClass = 'bg-emerald-50 border-emerald-400 text-emerald-900';
                    pvClass = 'bg-emerald-500 border-emerald-600 text-white shadow-xs';
                    pvLabel = cell.seat_no || 'S';
                } else if (cell.type === 'driver') {
                    edClass = 'bg-indigo-900 border-indigo-950 text-white';
                    pvClass = 'bg-indigo-900 border-indigo-950 text-white';
                    pvLabel = 'DRV';
                } else if (cell.type === 'disabled') {
                    disCount++;
                    edClass = 'bg-slate-700 border-slate-800 text-white';
                    pvClass = 'bg-slate-700 border-slate-800 text-slate-200';
                    pvLabel = cell.seat_no || 'X';
                } else if (cell.type === 'aisle') {
                    edClass = 'bg-amber-50 border-amber-200 text-amber-600';
                    pvLabel = '';
                }

                const showSeatInput = (cell.type === 'seat' || cell.type === 'disabled');
                editorHtml += `
                    <div class="slb-cell border rounded-lg p-1.5 text-center cursor-pointer select-none transition ${edClass}" data-idx="${idx}">
                        <div class="text-[9px] uppercase font-bold opacity-75">${cell.type === 'seat' ? cell.section : cell.type}</div>
                        ${showSeatInput
                            ? `<input type="text" class="slb-seat-input w-full mt-0.5 text-center text-[11px] font-bold bg-white/90 text-slate-900 rounded border border-slate-300 px-1 py-0.5 uppercase" data-idx="${idx}" value="${cell.seat_no || ''}">`
                            : `<div class="text-[11px] font-bold mt-0.5">${cell.type === 'driver' ? 'DRV' : (cell.type === 'aisle' ? 'AISLE' : '—')}</div>`
                        }
                    </div>
                `;

                previewHtml += `
                    <div class="h-10 rounded-lg border flex items-center justify-center text-[11px] font-bold ${pvClass}">
                        ${pvLabel}
                    </div>
                `;
            }

            editorHtml += '</div>';
            previewHtml += '</div>';
        }

        $('#slb_editor_grid').html(editorHtml);
        $('#slb_preview_grid').html(previewHtml);
        $('#slb_pax_count').text(paxCount);
        $('#slb_dis_count').text(disCount);
    }

    function openSeatLayoutBuilder(params) {
        $.get('{{ route("car.layouts.get") }}', params, function(res) {
            if (!res.success || !res.layout) return;
            const l = res.layout;
            $('#slb_layout_id').val(params.physical_vehicle_id && l.is_default ? '' : l.id);
            $('#slb_car_id').val(l.car_id || params.car_id);
            $('#slb_vehicle_id').val(params.physical_vehicle_id || '');
            $('#slb_name').val(params.vehicle_reg ? `${params.vehicle_reg} Layout` : l.name);
            $('#slb_rows').val(l.rows);
            $('#slb_cols').val(l.cols);
            $('#slb_driver_pos').val(l.driver_position || 'right');
            $('#slb_reg_cap').val(l.registered_capacity || 5);
            $('#slb_is_default').prop('checked', !!l.is_default && !params.physical_vehicle_id);

            currentRows = parseInt(l.rows, 10);
            currentCols = parseInt(l.cols, 10);
            currentCells = JSON.parse(JSON.stringify(l.layout_json || []));
            renderLayoutBuilder();
            $('#seatLayoutBuilderModal').removeClass('hidden').addClass('flex');
        });
    }

    $('#fv_open_default_layout').on('click', function() {
        openSeatLayoutBuilder({ car_id: currentCarId });
    });

    $(document).on('click', '.fv-layout-btn', function() {
        const v = $(this).data('vehicle');
        openSeatLayoutBuilder({
            car_id: v.car_id,
            physical_vehicle_id: v.id,
            layout_id: v.seat_layout_id || '',
            vehicle_reg: v.registration_number
        });
    });

    $('.slb-tool').on('click', function() {
        $('.slb-tool').removeClass('bg-emerald-600 text-white').addClass('bg-slate-100 text-slate-700 border');
        $(this).removeClass('bg-slate-100 text-slate-700 border').addClass('bg-emerald-600 text-white');
        activeTool = $(this).data('tool');
        activeSection = $(this).data('section') || 'middle';
    });

    $(document).on('click', '.slb-cell', function(e) {
        if ($(e.target).hasClass('slb-seat-input')) return;
        const idx = $(this).data('idx');
        const cell = currentCells[idx];
        if (!cell) return;

        if (activeTool === 'driver') {
            currentCells.forEach(c => {
                if (c.type === 'driver') {
                    c.type = 'empty';
                    c.seat_no = '';
                }
            });
            cell.type = 'driver';
            cell.seat_no = 'DRV';
            cell.section = 'front';
            cell.is_disabled = false;
        } else if (activeTool === 'seat') {
            cell.type = 'seat';
            cell.section = activeSection;
            cell.is_disabled = false;
            if (!cell.seat_no || cell.seat_no === 'DRV') {
                const count = currentCells.filter(c => c.type === 'seat' || c.type === 'disabled').length;
                cell.seat_no = (activeSection === 'front' ? 'F' : (activeSection === 'rear' ? 'R' : 'S')) + count;
            }
        } else if (activeTool === 'disabled') {
            cell.type = 'disabled';
            cell.is_disabled = true;
            if (!cell.seat_no || cell.seat_no === 'DRV') {
                cell.seat_no = 'X' + (currentCells.filter(c => c.type === 'disabled').length);
            }
        } else {
            cell.type = activeTool;
            cell.seat_no = '';
            cell.is_disabled = false;
        }
        renderLayoutBuilder();
    });

    $(document).on('input', '.slb-seat-input', function() {
        const idx = $(this).data('idx');
        if (currentCells[idx]) {
            currentCells[idx].seat_no = $(this).val().toUpperCase().trim();
        }
    });

    $(document).on('change', '.slb-seat-input', function() {
        renderLayoutBuilder();
    });

    $('#slb_rows, #slb_cols').on('change', function() {
        const r = Math.min(20, Math.max(1, parseInt($('#slb_rows').val(), 10) || 3));
        const c = Math.min(8, Math.max(2, parseInt($('#slb_cols').val(), 10) || 4));
        rebuildGridDimensions(r, c);
    });

    $('#slb_auto_number').on('click', function() {
        let f = 1, m = 1, rr = 1;
        currentCells.forEach(c => {
            if (c.type === 'seat') {
                if (c.section === 'front') c.seat_no = 'F' + (f++);
                else if (c.section === 'rear') c.seat_no = 'R' + (rr++);
                else c.seat_no = 'M' + (m++);
            }
        });
        renderLayoutBuilder();
    });

    $('#slb_close, #slb_cancel').on('click', () => $('#seatLayoutBuilderModal').addClass('hidden').removeClass('flex'));

    $('#slb_save').on('click', function() {
        const payload = {
            _token: '{{ csrf_token() }}',
            layout_id: $('#slb_layout_id').val() || null,
            car_id: $('#slb_car_id').val(),
            physical_vehicle_id: $('#slb_vehicle_id').val() || null,
            name: $('#slb_name').val(),
            rows: currentRows,
            cols: currentCols,
            driver_position: $('#slb_driver_pos').val(),
            registered_capacity: $('#slb_reg_cap').val(),
            layout_json: currentCells,
            is_default: $('#slb_is_default').is(':checked') ? 1 : 0
        };

        $.post('{{ route("car.layouts.save") }}', payload, function(res) {
            if (res.success) {
                $.toastr.success(res.message);
                $('#seatLayoutBuilderModal').addClass('hidden').removeClass('flex');
                if (currentCarId) loadCarVehicles(currentCarId);
            } else {
                $.toastr.error(res.message || 'Failed to save layout.');
            }
        }).fail(function(xhr) {
            const msg = xhr.responseJSON?.message || Object.values(xhr.responseJSON?.errors || {})[0]?.[0] || 'Invalid layout configuration.';
            $.toastr.error(msg);
        });
    });
});
</script>
