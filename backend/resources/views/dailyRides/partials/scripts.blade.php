<script>
$(document).ready(function() {
    // =========================================================================
    // GLOBAL TOP PROCESSING BAR & AUTOMATIC BUTTON SPINNER ENGINE
    // =========================================================================
    let sbdAjaxCount = 0;
    let sbdBarTimer = null;
    let sbdLastClickedBtn = null;
    let sbdLastClickTs = 0;

    function sbdStartBar() {
        clearInterval(sbdBarTimer);
        const $wrap = $('#sbdGlobalBarWrap');
        const $fill = $('#sbdGlobalBarFill');
        $wrap.removeClass('hidden');
        let pct = 22;
        $fill.css('width', pct + '%');
        sbdBarTimer = setInterval(() => {
            pct = Math.min(90, pct + Math.max(2, (90 - pct) * 0.2));
            $fill.css('width', pct + '%');
        }, 180);
    }

    function sbdFinishBar() {
        clearInterval(sbdBarTimer);
        const $wrap = $('#sbdGlobalBarWrap');
        const $fill = $('#sbdGlobalBarFill');
        $fill.css('width', '100%');
        setTimeout(() => {
            if (sbdAjaxCount === 0) {
                $wrap.addClass('hidden');
                $fill.css('width', '0%');
            }
        }, 220);
    }

    function sbdPulseBarAndBtn(el, ms = 700) {
        sbdStartBar();
        const stop = sbdLockButton(el);
        setTimeout(() => {
            stop();
            if (sbdAjaxCount === 0) sbdFinishBar();
        }, ms);
    }

    function sbdLockButton(btn) {
        if (!btn || btn.dataset.sbdSpinning === '1') return () => {};
        btn.dataset.sbdSpinning = '1';
        btn.dataset.sbdOrigHtml = btn.innerHTML;
        btn.dataset.sbdWasDisabled = btn.disabled ? '1' : '0';
        btn.disabled = true;
        btn.classList.add('opacity-75', 'cursor-wait');

        const existingIcon = btn.querySelector('i.fas, i.far, i.fab, i.fa');
        if (existingIcon) {
            existingIcon.className = 'fas fa-spinner fa-spin' + (btn.textContent.trim() ? ' mr-1' : '');
        } else {
            btn.insertAdjacentHTML('afterbegin', '<i class="fas fa-spinner fa-spin mr-1"></i>');
        }

        return function unlock() {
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

    function renderLoadingRow($target, colspan, label = 'Loading...') {
        $target.html(`
            <tr>
                <td colspan="${colspan}" class="p-0">
                    <div class="w-full h-1 bg-slate-100 overflow-hidden">
                        <div class="h-full w-2/3 bg-gradient-to-r from-blue-600 via-indigo-500 to-emerald-500 animate-pulse"></div>
                    </div>
                    <div class="px-4 py-6 text-center text-xs text-slate-500">
                        <i class="fas fa-spinner fa-spin text-blue-600 mr-1.5"></i>${label}
                    </div>
                </td>
            </tr>
        `);
    }

    document.addEventListener('click', function(e) {
        const btn = e.target.closest('button, a[target="_blank"], a[href*="pdf"], a[href*="excel"]');
        if (!btn || btn.classList.contains('close-dr-modal') || btn.classList.contains('st-seat-btn')) return;
        if (btn.tagName === 'A') {
            sbdPulseBarAndBtn(btn, 750);
            return;
        }
        if (!btn.closest('.swal2-container')) {
            sbdLastClickedBtn = btn;
            sbdLastClickTs = Date.now();
        }
    }, true);

    document.addEventListener('submit', function(e) {
        const form = e.target;
        const submitBtn = form ? form.querySelector('button[type="submit"], input[type="submit"]') : null;
        if (submitBtn) {
            sbdLastClickedBtn = submitBtn;
            sbdLastClickTs = Date.now();
        }
    }, true);

    $(document).ajaxSend(function(evt, jqXHR) {
        sbdAjaxCount++;
        if (sbdAjaxCount === 1) sbdStartBar();

        let btn = null;
        if (sbdLastClickedBtn && (Date.now() - sbdLastClickTs) < 2500 && sbdLastClickedBtn.isConnected) {
            btn = sbdLastClickedBtn;
            sbdLastClickedBtn = null;
        }
        const unlock = btn ? sbdLockButton(btn) : null;
        jqXHR.always(function() {
            if (unlock) unlock();
            sbdAjaxCount = Math.max(0, sbdAjaxCount - 1);
            if (sbdAjaxCount === 0) sbdFinishBar();
        });
    });

    const CSRF = '{{ csrf_token() }}';
    let cachedRoutes = @json($routes);
    let cachedVehicles = @json($vehicles);
    let currentTripDetail = null;

    // Booking modal state
    let bkTripData = null;
    let bkSelectedSeats = [];
    let bkHoldToken = null;

    function fmtTime(t) {
        if (!t) return '-';
        const [hStr, mStr] = String(t).split(':');
        let h = parseInt(hStr, 10);
        const ampm = h >= 12 ? 'PM' : 'AM';
        h = h % 12 || 12;
        return `${String(h).padStart(2, '0')}:${mStr} ${ampm}`;
    }

    function fmtMoney(n) {
        return '₹' + parseFloat(n || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function badge(text, color) {
        const map = {
            green: 'bg-emerald-100 text-emerald-700',
            blue: 'bg-blue-100 text-blue-700',
            amber: 'bg-amber-100 text-amber-800',
            red: 'bg-red-100 text-red-700',
            slate: 'bg-slate-100 text-slate-700',
        };
        return `<span class="px-2 py-0.5 rounded-full text-[11px] font-semibold ${map[color] || map.slate}">${text}</span>`;
    }

    function tripStatusBadge(st) {
        const map = {
            scheduled: ['Scheduled', 'blue'],
            ready_for_departure: ['Ready', 'amber'],
            in_transit: ['In Transit', 'amber'],
            completed: ['Completed', 'green'],
            cancelled: ['Cancelled', 'red'],
        };
        const [lbl, clr] = map[st] || [st, 'slate'];
        return badge(lbl, clr);
    }

    function bookingStatusBadge(st) {
        const map = {
            pending: ['Pending', 'amber'],
            confirmed: ['Confirmed', 'green'],
            completed: ['Completed', 'blue'],
            cancelled: ['Cancelled', 'red'],
            expired: ['Expired', 'slate'],
            no_show: ['No Show', 'red'],
        };
        const [lbl, clr] = map[st] || [st, 'slate'];
        return badge(lbl, clr);
    }

    function paymentStatusBadge(st) {
        const map = {
            pending: ['Pending', 'amber'],
            paid: ['Paid', 'green'],
            failed: ['Failed', 'red'],
            refunded: ['Refunded', 'blue'],
            partially_refunded: ['Part. Refunded', 'amber'],
        };
        const [lbl, clr] = map[st] || [st, 'slate'];
        return badge(lbl, clr);
    }

    function showErr(xhr, fallback) {
        const json = xhr.responseJSON || {};
        const firstErr = json.errors ? Object.values(json.errors)[0]?.[0] : null;
        $.toastr.error(firstErr || json.message || fallback || 'Operation failed.');
    }

    function refreshSummary() {
        $.get('{{ route("dailyRides.summary") }}', function(res) {
            if (!res.success || !res.stats) return;
            $('#stat_today_trips').text(res.stats.today_total_trips);
            $('#stat_upcoming_trips').text(res.stats.upcoming_trips);
            $('#stat_booked_seats').text(res.stats.booked_seats);
            $('#stat_available_seats').text(res.stats.available_seats);
            $('#stat_today_revenue').text(fmtMoney(res.stats.today_revenue));
        });
    }

    // ================= TAB NAVIGATION (PERSISTED ON REFRESH) =================
    function activateTab(tabName) {
        if (!$(`#tab-${tabName}`).length) tabName = 'trips';
        $('.dr-tab-btn').removeClass('border-blue-600 text-blue-600').addClass('border-transparent text-slate-600');
        $(`.dr-tab-btn[data-tab="${tabName}"]`).addClass('border-blue-600 text-blue-600').removeClass('border-transparent text-slate-600');
        $('.dr-tab-pane').addClass('hidden');
        $(`#tab-${tabName}`).removeClass('hidden');

        localStorage.setItem('sbd_dr_active_tab', tabName);
        const url = new URL(window.location);
        url.searchParams.set('tab', tabName);
        window.history.replaceState({}, '', url);

        if (tabName === 'trips') loadTrips();
        if (tabName === 'routes') loadRoutes();
        if (tabName === 'schedules') loadSchedules();
        if (tabName === 'bookings') loadBookings();
        if (tabName === 'calendar') loadCalendar();
        if (tabName === 'reports') loadReports();
    }

    $(document).on('click', '.dr-tab-btn', function() {
        activateTab($(this).data('tab'));
    });

    const urlTab = new URLSearchParams(window.location.search).get('tab');
    const savedTab = urlTab || localStorage.getItem('sbd_dr_active_tab') || 'trips';
    activateTab(savedTab);

    // Close modals
    $(document).on('click', '.close-dr-modal', function() {
        $(this).closest('.fixed').addClass('hidden').removeClass('flex');
    });

    // ================= 1. ROUTES TAB & MODAL =================
    function populateRouteSelects() {
        let opts = '<option value="">-- Select Route --</option>';
        cachedRoutes.forEach(r => {
            opts += `<option value="${r.id}" data-fare="${r.default_fare}" data-dur="${r.estimated_duration_minutes}" data-rev="${r.reverse_route_id || ''}">${r.route_code} — ${r.route_name}</option>`;
        });
        $('#sch_route_id, #sch_ret_route_id, #bk_route_id').html(opts);
    }
    populateRouteSelects();

    function loadRoutes() {
        renderLoadingRow($('#tbodyRoutes'), 11, 'Loading routes...');
        $.get('{{ route("dailyRides.routes.list") }}', {
            search: $('#flt_route_search').val(),
            status: $('#flt_route_status').val()
        }, function(res) {
            if (!res.success) return;
            cachedRoutes = res.routes || [];
            populateRouteSelects();
            if (!cachedRoutes.length) {
                $('#tbodyRoutes').html('<tr><td colspan="11" class="px-4 py-8 text-center text-slate-400">No routes found. Click "Add Route" to create one.</td></tr>');
                return;
            }
            let html = '';
            cachedRoutes.forEach((r, idx) => {
                const stBadge = r.status === 'active' ? badge('Active', 'green') : badge('Inactive', 'red');
                const stopsTxt = (r.stops || []).map(s => s.stop_name).join(', ') || '<span class="text-slate-400">Direct</span>';
                html += `
                    <tr class="hover:bg-slate-50">
                        <td class="px-3 py-2.5">${idx + 1}</td>
                        <td class="px-3 py-2.5 font-bold text-blue-600">${r.route_code}</td>
                        <td class="px-3 py-2.5 font-semibold text-slate-800">${r.route_name}</td>
                        <td class="px-3 py-2.5">${r.from_location}</td>
                        <td class="px-3 py-2.5">${r.to_location}</td>
                        <td class="px-3 py-2.5 text-center" title="${$('<div>').text(stopsTxt).text()}">
                            <span class="px-2 py-0.5 bg-slate-100 rounded text-xs font-semibold">${(r.stops || []).length}</span>
                        </td>
                        <td class="px-3 py-2.5">${r.distance_km} km</td>
                        <td class="px-3 py-2.5">${r.estimated_duration_minutes} mins</td>
                        <td class="px-3 py-2.5 font-semibold">${fmtMoney(r.default_fare)}</td>
                        <td class="px-3 py-2.5">${stBadge}</td>
                        <td class="px-3 py-2.5 text-right space-x-1 whitespace-nowrap">
                            <button type="button" class="rt-edit-btn px-2 py-1 bg-blue-600 hover:bg-blue-700 text-white rounded text-[11px] font-semibold" data-route='${JSON.stringify(r)}'>Edit</button>
                            <button type="button" class="rt-rev-btn px-2 py-1 bg-indigo-600 hover:bg-indigo-700 text-white rounded text-[11px] font-semibold" data-id="${r.id}" title="Create Reverse Route">Reverse</button>
                            <button type="button" class="rt-toggle-btn px-2 py-1 ${r.status === 'active' ? 'bg-red-600 hover:bg-red-700' : 'bg-emerald-600 hover:bg-emerald-700'} text-white rounded text-[11px] font-semibold" data-id="${r.id}">${r.status === 'active' ? 'Deactivate' : 'Activate'}</button>
                        </td>
                    </tr>
                `;
            });
            $('#tbodyRoutes').html(html);
        });
    }

    $('#btnFilterRoutes').on('click', loadRoutes);

    // =========================================================================
    // GOOGLE MAPS ROUTE & STOP PICKER + TRIP PREVIEW
    // =========================================================================
    let drMap = null;
    let drDirectionsService = null;
    let drDirectionsRenderer = null;
    let drGeocoder = null;
    let drOriginAutocomplete = null;
    let drDestAutocomplete = null;
    let drMarkers = [];
    let drFallbackPolyline = null;
    let drStopRowCounter = 0;

    let tdMap = null;
    let tdDirectionsRenderer = null;
    let tdFallbackPolyline = null;
    let tdMarkers = [];

    function hasGmaps() {
        return typeof google !== 'undefined' && google.maps;
    }

    function clearDrOverlays() {
        drMarkers.forEach(m => m.setMap(null));
        drMarkers = [];
        if (drFallbackPolyline) {
            drFallbackPolyline.setMap(null);
            drFallbackPolyline = null;
        }
    }

    function parseCoord(val) {
        const n = parseFloat(val);
        return Number.isFinite(n) ? n : null;
    }

    function haversineKm(lat1, lng1, lat2, lng2) {
        const R = 6371;
        const dLat = (lat2 - lat1) * Math.PI / 180;
        const dLng = (lng2 - lng1) * Math.PI / 180;
        const a = Math.sin(dLat / 2) ** 2 +
            Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) * Math.sin(dLng / 2) ** 2;
        return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    }

    function geocodeDrAddress(address, cb) {
        if (!hasGmaps() || !address || address.trim().length < 2) return;
        const applyBias = (req) => {
            const b = getOriginBiasBounds();
            if (b) req.bounds = b;
            return req;
        };
        if (drMap && google.maps.places && google.maps.places.PlacesService) {
            const ps = new google.maps.places.PlacesService(drMap);
            const fLat = parseCoord($('#rt_from_lat').val());
            const fLng = parseCoord($('#rt_from_lng').val());
            const pq = { query: address, fields: ['geometry', 'formatted_address', 'name'] };
            if (fLat !== null && fLng !== null) {
                pq.locationBias = new google.maps.Circle({ center: { lat: fLat, lng: fLng }, radius: 50000 });
            }
            ps.findPlaceFromQuery(pq, (places, pStatus) => {
                if (pStatus === google.maps.places.PlacesServiceStatus.OK && places?.[0]?.geometry?.location) {
                    const loc = places[0].geometry.location;
                    cb(loc.lat().toFixed(7), loc.lng().toFixed(7), places[0].formatted_address || places[0].name || address);
                    return;
                }
                (drGeocoder || new google.maps.Geocoder()).geocode(applyBias({ address, componentRestrictions: { country: 'IN' } }), (res, st) => {
                    if (st === 'OK' && res?.[0]?.geometry?.location) {
                        const loc = res[0].geometry.location;
                        cb(loc.lat().toFixed(7), loc.lng().toFixed(7), res[0].formatted_address || address);
                    }
                });
            });
        } else {
            (drGeocoder || new google.maps.Geocoder()).geocode(applyBias({ address, componentRestrictions: { country: 'IN' } }), (res, st) => {
                if (st === 'OK' && res?.[0]?.geometry?.location) {
                    const loc = res[0].geometry.location;
                    cb(loc.lat().toFixed(7), loc.lng().toFixed(7), res[0].formatted_address || address);
                }
            });
        }
    }

    function getOriginBiasBounds() {
        if (!hasGmaps()) return null;
        const lat = parseCoord($('#rt_from_lat').val()) ?? parseCoord($('#rt_to_lat').val());
        const lng = parseCoord($('#rt_from_lng').val()) ?? parseCoord($('#rt_to_lng').val());
        if (lat === null || lng === null) return null;
        return new google.maps.Circle({ center: { lat, lng }, radius: 60000 }).getBounds();
    }

    function bindDrPlacesInputs() {
        if (!hasGmaps() || !google.maps.places) return;
        const fromEl = document.getElementById('rt_from');
        const toEl = document.getElementById('rt_to');

        if (fromEl && !drOriginAutocomplete) {
            drOriginAutocomplete = new google.maps.places.Autocomplete(fromEl, {
                componentRestrictions: { country: 'in' },
            });
            drOriginAutocomplete.addListener('place_changed', () => {
                const place = drOriginAutocomplete.getPlace();
                if (place && place.geometry && place.geometry.location) {
                    $('#rt_from_lat').val(place.geometry.location.lat().toFixed(7));
                    $('#rt_from_lng').val(place.geometry.location.lng().toFixed(7));
                    recalculateDrRoute();
                } else {
                    geocodeDrAddress(fromEl.value, (lat, lng, addr) => {
                        $('#rt_from_lat').val(lat);
                        $('#rt_from_lng').val(lng);
                        if (addr && !fromEl.value.trim()) fromEl.value = addr;
                        recalculateDrRoute();
                    });
                }
            });
            fromEl.addEventListener('input', () => { $('#rt_from_lat, #rt_from_lng').val(''); });
            fromEl.addEventListener('blur', () => {
                setTimeout(() => {
                    if (fromEl.value.trim() && !$('#rt_from_lat').val()) {
                        geocodeDrAddress(fromEl.value, (lat, lng) => {
                            $('#rt_from_lat').val(lat);
                            $('#rt_from_lng').val(lng);
                            recalculateDrRoute();
                        });
                    }
                }, 250);
            });
        }

        if (toEl && !drDestAutocomplete) {
            drDestAutocomplete = new google.maps.places.Autocomplete(toEl, {
                componentRestrictions: { country: 'in' },
            });
            toEl.addEventListener('focus', () => {
                const b = getOriginBiasBounds();
                if (b) drDestAutocomplete.setBounds(b);
            });
            drDestAutocomplete.addListener('place_changed', () => {
                const place = drDestAutocomplete.getPlace();
                if (place && place.geometry && place.geometry.location) {
                    $('#rt_to_lat').val(place.geometry.location.lat().toFixed(7));
                    $('#rt_to_lng').val(place.geometry.location.lng().toFixed(7));
                    recalculateDrRoute();
                } else {
                    geocodeDrAddress(toEl.value, (lat, lng, addr) => {
                        $('#rt_to_lat').val(lat);
                        $('#rt_to_lng').val(lng);
                        if (addr && !toEl.value.trim()) toEl.value = addr;
                        recalculateDrRoute();
                    });
                }
            });
            toEl.addEventListener('input', () => { $('#rt_to_lat, #rt_to_lng').val(''); });
            toEl.addEventListener('blur', () => {
                setTimeout(() => {
                    if (toEl.value.trim() && !$('#rt_to_lat').val()) {
                        geocodeDrAddress(toEl.value, (lat, lng) => {
                            $('#rt_to_lat').val(lat);
                            $('#rt_to_lng').val(lng);
                            recalculateDrRoute();
                        });
                    }
                }, 250);
            });
        }
    }

    function bindStopAutocomplete($row) {
        if (!hasGmaps() || !google.maps.places) return;
        const inputEl = $row.find('.st-name')[0];
        if (!inputEl || inputEl.dataset.pacBound) return;
        inputEl.dataset.pacBound = '1';

        const ac = new google.maps.places.Autocomplete(inputEl, {
            componentRestrictions: { country: 'in' },
        });
        const bias = getOriginBiasBounds();
        if (bias) ac.setBounds(bias);

        inputEl.addEventListener('focus', () => {
            const b = getOriginBiasBounds();
            if (b) ac.setBounds(b);
        });
        inputEl.addEventListener('input', () => {
            $row.find('.st-lat, .st-lng').val('');
        });

        ac.addListener('place_changed', () => {
            const place = ac.getPlace();
            if (place && place.geometry && place.geometry.location) {
                $row.find('.st-lat').val(place.geometry.location.lat().toFixed(7));
                $row.find('.st-lng').val(place.geometry.location.lng().toFixed(7));
                if (!$row.find('.st-landmark').val() && place.formatted_address) {
                    $row.find('.st-landmark').val(place.formatted_address.substring(0, 120));
                }
                recalculateDrRoute();
            } else {
                geocodeDrAddress(inputEl.value, (lat, lng, addr) => {
                    $row.find('.st-lat').val(lat);
                    $row.find('.st-lng').val(lng);
                    if (!$row.find('.st-landmark').val() && addr) {
                        $row.find('.st-landmark').val(addr.substring(0, 120));
                    }
                    recalculateDrRoute();
                });
            }
        });

        inputEl.addEventListener('blur', () => {
            setTimeout(() => {
                if (inputEl.value.trim() && !$row.find('.st-lat').val()) {
                    geocodeDrAddress(inputEl.value, (lat, lng, addr) => {
                        $row.find('.st-lat').val(lat);
                        $row.find('.st-lng').val(lng);
                        if (!$row.find('.st-landmark').val() && addr) {
                            $row.find('.st-landmark').val(addr.substring(0, 120));
                        }
                        recalculateDrRoute();
                    });
                }
            }, 250);
        });
    }

    function initDrRouteMap() {
        if (!hasGmaps()) {
            $('#dr_map_status').text('Google Maps not loaded.');
            return;
        }
        const mapEl = document.getElementById('dr_route_map');
        if (!mapEl) return;

        if (!drMap) {
            drMap = new google.maps.Map(mapEl, {
                center: { lat: 23.1686, lng: 79.9339 },
                zoom: 6,
                mapTypeControl: false,
                streetViewControl: false,
                fullscreenControl: true,
            });
            drDirectionsService = new google.maps.DirectionsService();
            drDirectionsRenderer = new google.maps.DirectionsRenderer({
                map: drMap,
                suppressMarkers: false,
            });
            drGeocoder = new google.maps.Geocoder();
        }

        bindDrPlacesInputs();
        setTimeout(() => {
            google.maps.event.trigger(drMap, 'resize');
            recalculateDrRoute();
        }, 180);
    }

    function plotMarkersFallback(points) {
        clearDrOverlays();
        if (drDirectionsRenderer) drDirectionsRenderer.setDirections({ routes: [] });
        const bounds = new google.maps.LatLngBounds();
        const path = [];
        points.forEach((pt, idx) => {
            const pos = { lat: pt.lat, lng: pt.lng };
            path.push(pos);
            bounds.extend(pos);
            const marker = new google.maps.Marker({
                position: pos,
                map: drMap,
                label: pt.label || String(idx + 1),
                title: pt.title || '',
            });
            drMarkers.push(marker);
        });
        if (path.length >= 2) {
            drFallbackPolyline = new google.maps.Polyline({
                path,
                map: drMap,
                strokeColor: '#2563eb',
                strokeWeight: 4,
            });
            let km = 0;
            for (let i = 1; i < path.length; i++) {
                km += haversineKm(path[i - 1].lat, path[i - 1].lng, path[i].lat, path[i].lng);
            }
            if (!$('#rt_distance').val() || parseFloat($('#rt_distance').val()) === 0) {
                $('#rt_distance').val(km.toFixed(1));
            }
            drMap.fitBounds(bounds);
        } else if (path.length === 1) {
            drMap.setCenter(path[0]);
            drMap.setZoom(13);
        }
    }

    function recalculateDrRoute() {
        if (!hasGmaps() || !drMap) return;

        const fLat = parseCoord($('#rt_from_lat').val());
        const fLng = parseCoord($('#rt_from_lng').val());
        const tLat = parseCoord($('#rt_to_lat').val());
        const tLng = parseCoord($('#rt_to_lng').val());
        const fromText = ($('#rt_from').val() || '').trim();
        const toText = ($('#rt_to').val() || '').trim();

        const origin = (fLat !== null && fLng !== null) ? { lat: fLat, lng: fLng } : (fromText || null);
        const destination = (tLat !== null && tLng !== null) ? { lat: tLat, lng: tLng } : (toText || null);

        const coordPoints = [];
        if (fLat !== null && fLng !== null) coordPoints.push({ lat: fLat, lng: fLng, label: 'A', title: fromText || 'Origin' });

        const stopRows = [];
        const waypoints = [];
        $('#rt_stops_wrap .rt-stop-row').each(function(idx) {
            const $row = $(this);
            const sLat = parseCoord($row.find('.st-lat').val());
            const sLng = parseCoord($row.find('.st-lng').val());
            const sName = ($row.find('.st-name').val() || '').trim();
            const loc = (sLat !== null && sLng !== null) ? { lat: sLat, lng: sLng } : (sName || null);
            if (loc) {
                stopRows.push($row);
                waypoints.push({ location: loc, stopover: true });
                if (sLat !== null && sLng !== null) {
                    coordPoints.push({ lat: sLat, lng: sLng, label: String(idx + 1), title: sName || `Stop ${idx + 1}` });
                }
            }
        });
        if (tLat !== null && tLng !== null) coordPoints.push({ lat: tLat, lng: tLng, label: 'B', title: toText || 'Destination' });

        if (!origin || !destination) {
            if (coordPoints.length) plotMarkersFallback(coordPoints);
            return;
        }

        clearDrOverlays();
        $('#dr_map_status').text('Calculating Google Maps route...');

        drDirectionsService.route({
            origin,
            destination,
            waypoints,
            optimizeWaypoints: false,
            travelMode: google.maps.TravelMode.DRIVING,
        }, (result, status) => {
            if (status === google.maps.DirectionsStatus.OK && result.routes?.length) {
                drDirectionsRenderer.setDirections(result);
                const legs = result.routes[0].legs || [];
                let totalMeters = 0;
                let totalSecs = 0;
                let cumulativeMins = 0;

                legs.forEach((leg, i) => {
                    totalMeters += leg.distance?.value || 0;
                    totalSecs += leg.duration?.value || 0;
                    cumulativeMins += Math.round((leg.duration?.value || 0) / 60);
                    if (i < stopRows.length) {
                        stopRows[i].find('.st-offset').val(cumulativeMins);
                    }
                });

                const km = (totalMeters / 1000).toFixed(1);
                const mins = Math.max(5, Math.round(totalSecs / 60));
                $('#rt_distance').val(km);
                $('#rt_duration').val(mins);

                // Backfill origin/dest coords if resolved by address text
                if (legs[0]?.start_location && !$('#rt_from_lat').val()) {
                    $('#rt_from_lat').val(legs[0].start_location.lat().toFixed(7));
                    $('#rt_from_lng').val(legs[0].start_location.lng().toFixed(7));
                }
                const lastLeg = legs[legs.length - 1];
                if (lastLeg?.end_location && !$('#rt_to_lat').val()) {
                    $('#rt_to_lat').val(lastLeg.end_location.lat().toFixed(7));
                    $('#rt_to_lng').val(lastLeg.end_location.lng().toFixed(7));
                }

                $('#dr_map_status').html(`<span class="text-emerald-700 font-semibold">Route mapped: ${km} km · ${mins} mins</span>`);
            } else {
                plotMarkersFallback(coordPoints);
                $('#dr_map_status').html(`<span class="text-amber-700">Road directions unavailable (${status}); pins plotted.</span>`);
            }
        });
    }

    function renderTripDetailMap(route) {
        const $wrap = $('#td_route_map_wrap');
        if (!hasGmaps() || !route) {
            $wrap.addClass('hidden');
            return;
        }
        const fLat = parseCoord(route.from_lat);
        const fLng = parseCoord(route.from_lng);
        const tLat = parseCoord(route.to_lat);
        const tLng = parseCoord(route.to_lng);
        const origin = (fLat !== null && fLng !== null) ? { lat: fLat, lng: fLng } : (route.from_location || null);
        const destination = (tLat !== null && tLng !== null) ? { lat: tLat, lng: tLng } : (route.to_location || null);

        if (!origin || !destination) {
            $wrap.addClass('hidden');
            return;
        }

        $wrap.removeClass('hidden');
        $('#td_route_map_meta').text(`${route.distance_km || 0} km · ${route.estimated_duration_minutes || 0} mins · ${(route.stops || []).length} stop(s)`);

        const mapEl = document.getElementById('td_route_map');
        if (!tdMap) {
            tdMap = new google.maps.Map(mapEl, {
                center: { lat: fLat || 23.1686, lng: fLng || 79.9339 },
                zoom: 9,
                mapTypeControl: false,
                streetViewControl: false,
            });
            tdDirectionsRenderer = new google.maps.DirectionsRenderer({ map: tdMap });
        }
        tdMarkers.forEach(m => m.setMap(null));
        tdMarkers = [];
        if (tdFallbackPolyline) { tdFallbackPolyline.setMap(null); tdFallbackPolyline = null; }

        const waypoints = (route.stops || [])
            .map(s => {
                const sLat = parseCoord(s.lat);
                const sLng = parseCoord(s.lng);
                const loc = (sLat !== null && sLng !== null) ? { lat: sLat, lng: sLng } : (s.stop_name || null);
                return loc ? { location: loc, stopover: true } : null;
            })
            .filter(Boolean);

        setTimeout(() => {
            google.maps.event.trigger(tdMap, 'resize');
            const svc = drDirectionsService || new google.maps.DirectionsService();
            svc.route({
                origin,
                destination,
                waypoints,
                travelMode: google.maps.TravelMode.DRIVING,
            }, (result, status) => {
                if (status === google.maps.DirectionsStatus.OK && result.routes?.length) {
                    tdDirectionsRenderer.setDirections(result);
                } else if (fLat !== null && fLng !== null && tLat !== null && tLng !== null) {
                    tdDirectionsRenderer.setDirections({ routes: [] });
                    const pts = [{ lat: fLat, lng: fLng }, { lat: tLat, lng: tLng }];
                    const b = new google.maps.LatLngBounds();
                    pts.forEach((p, idx) => {
                        b.extend(p);
                        tdMarkers.push(new google.maps.Marker({ position: p, map: tdMap, label: idx === 0 ? 'A' : 'B' }));
                    });
                    tdFallbackPolyline = new google.maps.Polyline({ path: pts, map: tdMap, strokeColor: '#2563eb', strokeWeight: 3 });
                    tdMap.fitBounds(b);
                }
            });
        }, 200);
    }

    function addRouteStopRow(s = {}) {
        const seq = $('#rt_stops_wrap .rt-stop-row').length + 1;
        const rowKey = 'stop_' + (++drStopRowCounter);
        const $row = $(`
            <div class="rt-stop-row grid grid-cols-1 sm:grid-cols-12 gap-2 items-center bg-slate-50 p-2 rounded-lg border border-slate-200" data-row-key="${rowKey}">
                <input type="hidden" class="st-lat" value="${s.lat ?? ''}">
                <input type="hidden" class="st-lng" value="${s.lng ?? ''}">
                <div class="sm:col-span-4">
                    <input type="text" autocomplete="off" class="st-name w-full px-2 py-1 bg-white border border-slate-300 rounded text-xs" placeholder="Search intermediate stop *" value="${s.stop_name || ''}" required>
                </div>
                <div class="sm:col-span-1">
                    <input type="number" class="st-seq w-full px-2 py-1 bg-white border border-slate-300 rounded text-xs" value="${s.stop_sequence || seq}" min="1" title="Sequence">
                </div>
                <div class="sm:col-span-2">
                    <input type="number" class="st-offset w-full px-2 py-1 bg-white border border-slate-300 rounded text-xs" placeholder="Offset mins" value="${s.arrival_offset_minutes ?? 0}" min="0" title="Arrival offset (mins)">
                </div>
                <div class="sm:col-span-2">
                    <input type="text" class="st-landmark w-full px-2 py-1 bg-white border border-slate-300 rounded text-xs" placeholder="Landmark" value="${s.landmark || ''}">
                </div>
                <div class="sm:col-span-2 flex items-center gap-2 text-[11px]">
                    <label class="inline-flex items-center gap-1"><input type="checkbox" class="st-pickup" ${(s.pickup_allowed ?? true) ? 'checked' : ''}> Pickup</label>
                    <label class="inline-flex items-center gap-1"><input type="checkbox" class="st-drop" ${(s.drop_allowed ?? true) ? 'checked' : ''}> Drop</label>
                </div>
                <div class="sm:col-span-1 text-right">
                    <button type="button" class="rt-del-stop text-red-600 hover:text-red-800 text-xs font-bold px-1.5">&times;</button>
                </div>
            </div>
        `);
        $('#rt_stops_wrap').append($row);
        bindStopAutocomplete($row);
    }

    $('#btnOpenAddRoute').on('click', function() {
        $('#rt_id').val('');
        $('#formRoute')[0].reset();
        $('#rt_from_lat, #rt_from_lng, #rt_to_lat, #rt_to_lng').val('');
        $('#rt_stops_wrap').empty();
        $('#dr_map_status').text('Type in location search boxes and pick from suggestions');
        $('#modalRouteTitle').text('Add Daily Ride Route');
        $('#modalRoute').removeClass('hidden').addClass('flex');
        initDrRouteMap();
    });

    $('#btnAddRouteStop').on('click', () => addRouteStopRow());
    $(document).on('click', '.rt-del-stop', function() {
        $(this).closest('.rt-stop-row').remove();
        recalculateDrRoute();
    });
    $('#formRoute').on('keydown', '#rt_from, #rt_to, .st-name', function(e) {
        if (e.key === 'Enter') e.preventDefault();
    });

    $(document).on('click', '.rt-edit-btn', function() {
        const r = $(this).data('route');
        $('#rt_id').val(r.id);
        $('#rt_name').val(r.route_name);
        $('#rt_from').val(r.from_location);
        $('#rt_from_lat').val(r.from_lat ?? '');
        $('#rt_from_lng').val(r.from_lng ?? '');
        $('#rt_to').val(r.to_location);
        $('#rt_to_lat').val(r.to_lat ?? '');
        $('#rt_to_lng').val(r.to_lng ?? '');
        $('#rt_distance').val(r.distance_km);
        $('#rt_duration').val(r.estimated_duration_minutes);
        $('#rt_fare').val(r.default_fare);
        $('#rt_status').val(r.status);
        $('#rt_stops_wrap').empty();
        (r.stops || []).forEach(s => addRouteStopRow(s));
        $('#modalRouteTitle').text(`Edit Route — ${r.route_code}`);
        $('#modalRoute').removeClass('hidden').addClass('flex');
        initDrRouteMap();
    });

    $('#formRoute').on('submit', function(e) {
        e.preventDefault();
        const id = $('#rt_id').val();
        const stops = [];
        $('#rt_stops_wrap .rt-stop-row').each(function() {
            const name = $(this).find('.st-name').val().trim();
            if (!name) return;
            stops.push({
                stop_name: name,
                stop_sequence: parseInt($(this).find('.st-seq').val(), 10) || 1,
                arrival_offset_minutes: parseInt($(this).find('.st-offset').val(), 10) || 0,
                landmark: $(this).find('.st-landmark').val(),
                pickup_allowed: $(this).find('.st-pickup').is(':checked') ? 1 : 0,
                drop_allowed: $(this).find('.st-drop').is(':checked') ? 1 : 0,
                lat: $(this).find('.st-lat').val() || null,
                lng: $(this).find('.st-lng').val() || null,
            });
        });

        const url = id ? `{{ url('panel/daily-rides/routes') }}/${id}` : '{{ route("dailyRides.routes.store") }}';
        $.post(url, {
            _token: CSRF,
            _method: id ? 'PUT' : 'POST',
            route_name: $('#rt_name').val(),
            from_location: $('#rt_from').val(),
            from_lat: $('#rt_from_lat').val() || null,
            from_lng: $('#rt_from_lng').val() || null,
            to_location: $('#rt_to').val(),
            to_lat: $('#rt_to_lat').val() || null,
            to_lng: $('#rt_to_lng').val() || null,
            distance_km: $('#rt_distance').val(),
            estimated_duration_minutes: $('#rt_duration').val(),
            default_fare: $('#rt_fare').val(),
            status: $('#rt_status').val(),
            stops: stops,
        }, function(res) {
            if (res.success) {
                $.toastr.success(res.message);
                $('#modalRoute').addClass('hidden').removeClass('flex');
                loadRoutes();
            }
        }).fail(xhr => showErr(xhr, 'Failed to save route.'));
    });

    $(document).on('click', '.rt-rev-btn', function() {
        const id = $(this).data('id');
        $.post(`{{ url('panel/daily-rides/routes') }}/${id}/reverse`, { _token: CSRF }, function(res) {
            $.toastr.success(res.message);
            loadRoutes();
        }).fail(xhr => showErr(xhr));
    });

    $(document).on('click', '.rt-toggle-btn', function() {
        const id = $(this).data('id');
        $.post(`{{ url('panel/daily-rides/routes') }}/${id}/toggle-status`, { _token: CSRF }, function(res) {
            $.toastr.success(res.message);
            loadRoutes();
        }).fail(xhr => showErr(xhr));
    });

    // ================= 2. SCHEDULES TAB & DRAWER =================
    function refreshScheduleVehicleDatalist(carId) {
        let opts = '';
        cachedVehicles
            .filter(v => !carId || String(v.car_id) === String(carId))
            .forEach(v => {
                opts += `<option value="${v.registration_number}">${v.bookable_passenger_capacity} pax</option>`;
            });
        $('#dr_vehicle_datalist').html(opts);
    }

    function syncCapacityFromCarAndVehicle() {
        const reg = ($('#sch_vehicle_reg').val() || '').trim().toUpperCase();
        const matched = reg ? cachedVehicles.find(v => String(v.registration_number).toUpperCase() === reg) : null;
        if (matched) {
            $('#sch_pax_cap').val(matched.bookable_passenger_capacity);
            if (!$('#sch_driver_name').val() && matched.driver?.name) {
                $('#sch_driver_name').val(matched.driver.name);
            }
            return;
        }
        const seats = parseInt($('#sch_car_id option:selected').data('seats'), 10);
        if (seats && !$('#sch_pax_cap').val()) {
            $('#sch_pax_cap').val(Math.max(1, seats - 1));
        }
    }

    $('#sch_car_id').on('change', function() {
        const carId = $(this).val();
        refreshScheduleVehicleDatalist(carId);
        const seats = parseInt($(this).find('option:selected').data('seats'), 10);
        if (seats) {
            $('#sch_pax_cap').val(Math.max(1, seats - 1));
        }
        syncCapacityFromCarAndVehicle();
    });

    $('#sch_vehicle_reg').on('input change', syncCapacityFromCarAndVehicle);

    $('#sch_route_id').on('change', function() {
        const opt = $(this).find('option:selected');
        if (!$('#sch_fare').val() && opt.data('fare')) {
            $('#sch_fare').val(opt.data('fare'));
        }
        if (opt.data('rev')) {
            $('#sch_ret_route_id').val(opt.data('rev'));
        }
        if (!$('#sch_ret_fare').val() && opt.data('fare')) {
            $('#sch_ret_fare').val(opt.data('fare'));
        }
    });

    $('#sch_frequency').on('change', function() {
        const v = $(this).val();
        $('#sch_weekdays_box').toggleClass('hidden', v !== 'weekly');
        if (v === 'one_time') {
            $('#sch_no_end').prop('checked', false).prop('disabled', true);
            $('#sch_end_date').prop('disabled', true).val('');
        } else {
            $('#sch_no_end').prop('disabled', false);
            $('#sch_end_date').prop('disabled', $('#sch_no_end').is(':checked'));
        }
    });

    $('#sch_no_end').on('change', function() {
        $('#sch_end_date').prop('disabled', $(this).is(':checked'));
        if ($(this).is(':checked')) $('#sch_end_date').val('');
    });

    $('#sch_add_return').on('change', function() {
        $('#sch_return_fields').toggleClass('hidden', !$(this).is(':checked'));
    });

    $('#btnOpenCreateSchedule').on('click', function() {
        $('#sch_id').val('');
        $('#formSchedule')[0].reset();
        $('#sch_no_end').prop('checked', true).prop('disabled', false);
        $('#sch_end_date').prop('disabled', true);
        $('#sch_online_enabled').prop('checked', true);
        $('#sch_weekdays_box').addClass('hidden');
        $('#sch_edit_scope_box').addClass('hidden');
        $('#sch_return_trip_section').removeClass('hidden');
        $('#sch_return_fields').addClass('hidden');
        refreshScheduleVehicleDatalist('');
        $('#sch_vehicle_reg').val('');
        $('#sch_driver_name').val('');
        $('#sch_pax_cap').val('');
        $('#modalScheduleTitle').text('Create Recurring Schedule');
        $('#modalSchedule').removeClass('hidden').addClass('flex');
    });

    function loadSchedules() {
        renderLoadingRow($('#tbodySchedules'), 10, 'Loading schedules...');
        $.get('{{ route("dailyRides.schedules.list") }}', {
            route_id: $('#flt_sched_route').val(),
            status: $('#flt_sched_status').val()
        }, function(res) {
            if (!res.success) return;
            const rows = res.schedules || [];
            if (!rows.length) {
                $('#tbodySchedules').html('<tr><td colspan="10" class="px-4 py-8 text-center text-slate-400">No schedules configured yet.</td></tr>');
                return;
            }
            const dayNames = {1:'Mon',2:'Tue',3:'Wed',4:'Thu',5:'Fri',6:'Sat',7:'Sun'};
            let html = '';
            rows.forEach(s => {
                const daysStr = s.frequency === 'weekly'
                    ? (s.days || []).map(d => dayNames[d.weekday]).join(', ')
                    : (s.frequency === 'daily' ? 'Every Day' : 'One-Time');
                const endTxt = s.no_end_date ? 'No End Date' : (s.end_date || '-');
                const stColor = s.status === 'active' ? 'green' : (s.status === 'paused' ? 'amber' : 'red');

                html += `
                    <tr class="hover:bg-slate-50">
                        <td class="px-3 py-2.5 font-bold text-blue-600">${s.schedule_code}</td>
                        <td class="px-3 py-2.5 font-semibold text-slate-800">${s.schedule_name}</td>
                        <td class="px-3 py-2.5">${s.route ? s.route.route_name : '-'}</td>
                        <td class="px-3 py-2.5">
                            <div class="font-semibold">${s.physical_vehicle ? s.physical_vehicle.registration_number : '-'}</div>
                            <div class="text-[11px] text-slate-400">${s.driver ? s.driver.name : 'No driver'}</div>
                        </td>
                        <td class="px-3 py-2.5 whitespace-nowrap">${fmtTime(s.departure_time)} → ${fmtTime(s.arrival_time)}</td>
                        <td class="px-3 py-2.5">
                            <div class="font-medium">${daysStr}</div>
                            <div class="text-[11px] text-slate-400">${s.start_date} to ${endTxt}</div>
                        </td>
                        <td class="px-3 py-2.5">${fmtMoney(s.fare_per_seat)} / <strong>${s.passenger_capacity}</strong> seats</td>
                        <td class="px-3 py-2.5 text-center font-bold">${s.trips_count ?? 0}</td>
                        <td class="px-3 py-2.5">${badge(s.status.toUpperCase(), stColor)}</td>
                        <td class="px-3 py-2.5 text-right space-x-1 whitespace-nowrap">
                            <button type="button" class="sch-edit-btn px-2 py-1 bg-blue-600 hover:bg-blue-700 text-white rounded text-[11px] font-semibold" data-sched='${JSON.stringify(s)}'>Edit</button>
                            <button type="button" class="sch-skip-btn px-2 py-1 bg-amber-500 hover:bg-amber-600 text-white rounded text-[11px] font-semibold" data-id="${s.id}" data-code="${s.schedule_code}">Skip Date</button>
                            <button type="button" class="sch-status-btn px-2 py-1 ${s.status === 'active' ? 'bg-slate-600' : 'bg-emerald-600'} text-white rounded text-[11px] font-semibold" data-id="${s.id}" data-next="${s.status === 'active' ? 'paused' : 'active'}">${s.status === 'active' ? 'Pause' : 'Resume'}</button>
                        </td>
                    </tr>
                `;
            });
            $('#tbodySchedules').html(html);
        });
    }
    $('#btnFilterSchedules').on('click', loadSchedules);

    $(document).on('click', '.sch-edit-btn', function() {
        const s = $(this).data('sched');
        $('#sch_id').val(s.id);
        $('#sch_name').val(s.schedule_name);
        $('#sch_route_id').val(s.route_id);
        $('#sch_car_id').val(s.car_id);
        refreshScheduleVehicleDatalist(s.car_id);
        $('#sch_vehicle_reg').val(s.physical_vehicle?.registration_number || '');
        $('#sch_driver_name').val(s.driver?.name || '');
        $('#sch_dep_time').val(String(s.departure_time).substring(0, 5));
        $('#sch_arr_time').val(String(s.arrival_time).substring(0, 5));
        $('#sch_pax_cap').val(s.passenger_capacity);
        $('#sch_fare').val(s.fare_per_seat);
        $('#sch_cutoff').val(s.booking_cutoff_minutes);
        $('#sch_frequency').val(s.frequency).trigger('change');
        $('.sch-weekday').prop('checked', false);
        (s.days || []).forEach(d => $(`.sch-weekday[value="${d.weekday}"]`).prop('checked', true));
        $('#sch_start_date').val(s.start_date);
        $('#sch_no_end').prop('checked', !!s.no_end_date);
        $('#sch_end_date').val(s.end_date || '').prop('disabled', !!s.no_end_date);
        $('#sch_online_enabled').prop('checked', !!s.online_booking_enabled);
        $('#sch_status').val(s.status);
        $('#sch_edit_scope_box').removeClass('hidden');
        $('#sch_return_trip_section').addClass('hidden');
        $('#modalScheduleTitle').text(`Edit Schedule — ${s.schedule_code}`);
        $('#modalSchedule').removeClass('hidden').addClass('flex');
    });

    $('#formSchedule').on('submit', function(e) {
        e.preventDefault();
        const id = $('#sch_id').val();
        const weekdays = [];
        $('.sch-weekday:checked').each(function() { weekdays.push(parseInt($(this).val(), 10)); });

        const url = id ? `{{ url('panel/daily-rides/schedules') }}/${id}` : '{{ route("dailyRides.schedules.store") }}';
        $.post(url, {
            _token: CSRF,
            _method: id ? 'PUT' : 'POST',
            schedule_name: $('#sch_name').val(),
            route_id: $('#sch_route_id').val(),
            car_id: $('#sch_car_id').val(),
            vehicle_registration_number: $('#sch_vehicle_reg').val().trim().toUpperCase(),
            driver_name: $('#sch_driver_name').val().trim() || null,
            passenger_capacity: $('#sch_pax_cap').val() || null,
            departure_time: $('#sch_dep_time').val(),
            arrival_time: $('#sch_arr_time').val(),
            fare_per_seat: $('#sch_fare').val(),
            booking_cutoff_minutes: $('#sch_cutoff').val(),
            frequency: $('#sch_frequency').val(),
            weekdays: weekdays,
            start_date: $('#sch_start_date').val(),
            end_date: $('#sch_end_date').val() || null,
            no_end_date: $('#sch_no_end').is(':checked') ? 1 : 0,
            online_booking_enabled: $('#sch_online_enabled').is(':checked') ? 1 : 0,
            status: $('#sch_status').val(),
            apply_scope: $('#sch_apply_scope').val(),
            add_return_trip: !id && $('#sch_add_return').is(':checked') ? 1 : 0,
            return_route_id: $('#sch_ret_route_id').val() || null,
            return_departure_time: $('#sch_ret_dep_time').val() || null,
            return_arrival_time: $('#sch_ret_arr_time').val() || null,
            return_fare_per_seat: $('#sch_ret_fare').val() || null,
        }, function(res) {
            if (res.success) {
                const savedSched = res.data?.schedule || res.schedule;
                if (savedSched?.physical_vehicle) {
                    const pv = savedSched.physical_vehicle;
                    pv.driver = savedSched.driver || null;
                    const idx = cachedVehicles.findIndex(v => String(v.id) === String(pv.id));
                    if (idx >= 0) cachedVehicles[idx] = pv;
                    else cachedVehicles.push(pv);
                }
                if (savedSched?.driver && !$(`#dr_driver_datalist option[value="${savedSched.driver.name}"]`).length) {
                    $('#dr_driver_datalist').append(`<option value="${savedSched.driver.name}"></option>`);
                }
                $.toastr.success(res.message);
                $('#modalSchedule').addClass('hidden').removeClass('flex');
                loadSchedules();
                refreshSummary();
            }
        }).fail(xhr => showErr(xhr, 'Failed to save schedule.'));
    });

    $(document).on('click', '.sch-status-btn', function() {
        const id = $(this).data('id');
        const next = $(this).data('next');
        $.post(`{{ url('panel/daily-rides/schedules') }}/${id}/toggle-status`, { _token: CSRF, status: next }, function(res) {
            $.toastr.success(res.message);
            loadSchedules();
            refreshSummary();
        }).fail(xhr => showErr(xhr));
    });

    $(document).on('click', '.sch-skip-btn', function() {
        const id = $(this).data('id');
        const code = $(this).data('code');
        Swal.fire({
            title: `Skip Date on ${code}`,
            html: `<input type="date" id="swal_skip_date" class="swal2-input" value="${$('#flt_trip_date').val()}">
                   <input type="text" id="swal_skip_reason" class="swal2-input" placeholder="Reason (optional)">`,
            showCancelButton: true,
            confirmButtonText: 'Skip Date'
        }).then(result => {
            if (!result.isConfirmed) return;
            sbdLastClickedBtn = document.querySelector(`.sch-skip-btn[data-id="${id}"]`);
            sbdLastClickTs = Date.now();
            const date = $('#swal_skip_date').val();
            const reason = $('#swal_skip_reason').val();
            if (!date) return;
            $.post(`{{ url('panel/daily-rides/schedules') }}/${id}/skip-date`, {
                _token: CSRF,
                exception_date: date,
                reason: reason
            }, function(res) {
                $.toastr.success(res.message);
                loadSchedules();
                refreshSummary();
            }).fail(xhr => showErr(xhr));
        });
    });

    // ================= 3. DAILY TRIPS TAB & TRIP DETAILS =================
    function loadTrips() {
        renderLoadingRow($('#tbodyTrips'), 12, 'Loading trips...');
        $.get('{{ route("dailyRides.trips.list") }}', {
            journey_date: $('#flt_trip_date').val(),
            route_id: $('#flt_trip_route').val(),
            physical_vehicle_id: $('#flt_trip_vehicle').val(),
            driver_id: $('#flt_trip_driver').val(),
            trip_status: $('#flt_trip_status').val(),
        }, function(res) {
            if (!res.success) return;
            const trips = res.trips || [];
            if (!trips.length) {
                $('#tbodyTrips').html('<tr><td colspan="12" class="px-4 py-8 text-center text-slate-400">No trips found for selected filters.</td></tr>');
                return;
            }
            let html = '';
            trips.forEach(t => {
                html += `
                    <tr class="hover:bg-slate-50">
                        <td class="px-3 py-2.5 font-bold text-blue-600">${t.trip_code}</td>
                        <td class="px-3 py-2.5 font-medium text-slate-800">${t.route ? t.route.route_name : '-'}</td>
                        <td class="px-3 py-2.5 whitespace-nowrap">${t.journey_date}</td>
                        <td class="px-3 py-2.5">
                            <div class="font-semibold">${t.physical_vehicle ? t.physical_vehicle.registration_number : '-'}</div>
                            <div class="text-[11px] text-slate-400">${t.driver ? t.driver.name : 'No driver'}</div>
                        </td>
                        <td class="px-3 py-2.5 whitespace-nowrap">${fmtTime(t.departure_time)}</td>
                        <td class="px-3 py-2.5 whitespace-nowrap">${fmtTime(t.arrival_time)}</td>
                        <td class="px-3 py-2.5 text-center font-semibold">${t.total_passenger_seats}</td>
                        <td class="px-3 py-2.5 text-center font-bold text-slate-900">${t.booked_seats_count}</td>
                        <td class="px-3 py-2.5 text-center font-bold text-emerald-700">${t.available_seats_count}</td>
                        <td class="px-3 py-2.5 text-right font-semibold">${fmtMoney(t.revenue_amount)}</td>
                        <td class="px-3 py-2.5">${tripStatusBadge(t.trip_status)}</td>
                        <td class="px-3 py-2.5 text-right space-x-1 whitespace-nowrap">
                            <button type="button" class="tr-view-btn px-2 py-1 bg-blue-600 hover:bg-blue-700 text-white rounded text-[11px] font-semibold" data-id="${t.id}">Details</button>
                            <button type="button" class="tr-book-btn px-2 py-1 bg-emerald-600 hover:bg-emerald-700 text-white rounded text-[11px] font-semibold" data-trip='${JSON.stringify({id:t.id, route_id:t.route_id, date:t.journey_date})}'>Book</button>
                            ${t.trip_status === 'scheduled' || t.trip_status === 'ready_for_departure' ? `<button type="button" class="tr-status-btn px-2 py-1 bg-indigo-600 text-white rounded text-[11px] font-semibold" data-id="${t.id}" data-status="in_transit">Start</button>` : ''}
                            ${t.trip_status === 'in_transit' ? `<button type="button" class="tr-status-btn px-2 py-1 bg-emerald-700 text-white rounded text-[11px] font-semibold" data-id="${t.id}" data-status="completed">Complete</button>` : ''}
                            ${t.trip_status !== 'cancelled' && t.trip_status !== 'completed' ? `<button type="button" class="tr-status-btn px-2 py-1 bg-red-600 text-white rounded text-[11px] font-semibold" data-id="${t.id}" data-status="cancelled">Cancel</button>` : ''}
                        </td>
                    </tr>
                `;
            });
            $('#tbodyTrips').html(html);
        });
    }

    $('#btnFilterTrips').on('click', loadTrips);
    $('#btnClearTripFilters').on('click', function() {
        $('#flt_trip_date, #flt_trip_route, #flt_trip_vehicle, #flt_trip_driver, #flt_trip_status').val('');
        loadTrips();
    });

    $('#btnSyncTrips').on('click', function() {
        $.post('{{ route("dailyRides.trips.generateNow") }}', { _token: CSRF }, function(res) {
            $.toastr.success(res.message);
            loadTrips();
            refreshSummary();
        }).fail(xhr => showErr(xhr));
    });

    $(document).on('click', '.tr-status-btn', function() {
        const id = $(this).data('id');
        const status = $(this).data('status');
        if (status === 'cancelled' && !confirm('Cancel this trip? Affected passengers will be logged.')) return;
        $.post(`{{ url('panel/daily-rides/trips') }}/${id}/status`, { _token: CSRF, trip_status: status }, function(res) {
            $.toastr.success(res.message);
            loadTrips();
            refreshSummary();
        }).fail(xhr => showErr(xhr));
    });

    function renderSeatMapGrid(containerSelector, layout, tripSeats, interactive = false, selectedList = []) {
        const rows = layout?.rows || 4;
        const cols = layout?.cols || 4;
        const cells = layout?.layout_json || [];
        const seatByNo = {};
        (tripSeats || []).forEach(s => { seatByNo[s.seat_number] = s; });

        let html = '';
        for (let r = 0; r < rows; r++) {
            html += `<div class="grid gap-1.5" style="grid-template-columns: repeat(${cols}, minmax(44px, 1fr))">`;
            for (let c = 0; c < cols; c++) {
                const cell = cells.find(x => x.row === r && x.col === c);
                if (!cell || cell.type === 'empty' || cell.type === 'aisle') {
                    html += `<div class="h-10 flex items-center justify-center text-[10px] text-slate-300">${cell?.type === 'aisle' ? '·' : ''}</div>`;
                    continue;
                }
                if (cell.type === 'driver') {
                    html += `<div class="h-10 rounded-lg bg-indigo-900 text-white flex items-center justify-center text-[10px] font-bold" title="Driver Seat (Locked)">DRV</div>`;
                    continue;
                }
                const seatObj = seatByNo[cell.seat_no] || { seat_number: cell.seat_no, status: cell.type === 'disabled' ? 'disabled' : 'available' };
                const st = seatObj.status;
                const isSelected = selectedList.includes(seatObj.seat_number);

                let cls = 'bg-emerald-500 text-white border-emerald-600';
                if (st === 'booked') cls = 'bg-slate-400 text-white border-slate-500 cursor-not-allowed';
                else if (st === 'held') cls = 'bg-amber-500 text-white border-amber-600 cursor-not-allowed';
                else if (st === 'disabled') cls = 'bg-slate-700 text-slate-200 border-slate-800 cursor-not-allowed';
                if (isSelected) cls = 'bg-blue-600 text-white border-blue-800 ring-2 ring-blue-300';

                const clickable = interactive && (st === 'available' || isSelected) ? 'bk-seat-cell cursor-pointer hover:opacity-90' : '';
                const paxTitle = seatObj.booking ? `${seatObj.booking.customer_name} (${seatObj.booking.booking_number})` : st;
                html += `<button type="button" class="h-10 rounded-lg border text-[11px] font-bold flex items-center justify-center ${cls} ${clickable}" data-seat="${seatObj.seat_number}" title="${paxTitle}">${seatObj.seat_number}</button>`;
            }
            html += '</div>';
        }
        $(containerSelector).html(html);
    }

    window.openTripDetails = function(tripId, defaultSubtab = 'overview') {
        $.get(`{{ url('panel/daily-rides/trips') }}/${tripId}`, function(res) {
            if (!res.success || !res.trip) return;
            const t = res.trip;
            currentTripDetail = t;

            $('#td_title').text(`${t.trip_code} (${t.route ? t.route.route_name : ''})`);
            $('#td_subtitle').text(`${t.journey_date} | ${fmtTime(t.departure_time)} → ${fmtTime(t.arrival_time)} | Vehicle: ${t.physical_vehicle?.registration_number || '-'} | Driver: ${t.driver?.name || 'Unassigned'}`);

            $('#td_info_strip').html(`
                <div class="bg-slate-50 border rounded-lg p-2.5"><div class="text-[10px] text-slate-500 uppercase font-semibold">Status</div><div class="mt-0.5">${tripStatusBadge(t.trip_status)}</div></div>
                <div class="bg-slate-50 border rounded-lg p-2.5"><div class="text-[10px] text-slate-500 uppercase font-semibold">Fare/Seat</div><div class="font-bold text-slate-900 mt-0.5">${fmtMoney(t.fare_per_seat)}</div></div>
                <div class="bg-slate-50 border rounded-lg p-2.5"><div class="text-[10px] text-slate-500 uppercase font-semibold">Total Seats</div><div class="font-bold text-slate-900 mt-0.5">${t.total_passenger_seats}</div></div>
                <div class="bg-slate-50 border rounded-lg p-2.5"><div class="text-[10px] text-slate-500 uppercase font-semibold">Booked</div><div class="font-bold text-slate-900 mt-0.5">${t.booked_seats_count}</div></div>
                <div class="bg-slate-50 border rounded-lg p-2.5"><div class="text-[10px] text-slate-500 uppercase font-semibold">Available</div><div class="font-bold text-emerald-700 mt-0.5">${t.available_seats_count}</div></div>
                <div class="bg-slate-50 border rounded-lg p-2.5"><div class="text-[10px] text-slate-500 uppercase font-semibold">Trip Revenue</div><div class="font-bold text-emerald-700 mt-0.5">${fmtMoney(t.revenue_amount)}</div></div>
            `);

            renderSeatMapGrid('#td_seat_map', t.seat_layout || t.physical_vehicle?.seat_layout, t.seats, false);

            // Trip Bookings
            let bHtml = '';
            (t.bookings || []).forEach(b => {
                bHtml += `<tr>
                    <td class="px-3 py-2 font-bold text-blue-600"><button type="button" class="bk-view-btn underline" data-id="${b.id}">${b.booking_number}</button></td>
                    <td class="px-3 py-2">${b.customer_name}<div class="text-[11px] text-slate-400">${b.customer_mobile}</div></td>
                    <td class="px-3 py-2 font-semibold">${(b.seat_numbers_json || []).join(', ')}</td>
                    <td class="px-3 py-2 font-semibold">${fmtMoney(b.total_fare)}</td>
                    <td class="px-3 py-2">${paymentStatusBadge(b.payment_status)}</td>
                    <td class="px-3 py-2">${bookingStatusBadge(b.booking_status)}</td>
                </tr>`;
            });
            $('#td_bookings_tbody').html(bHtml || '<tr><td colspan="6" class="px-3 py-6 text-center text-slate-400">No bookings for this trip yet.</td></tr>');

            // Passenger Manifest
            let pHtml = '';
            (t.passengers || []).forEach(p => {
                pHtml += `<tr>
                    <td class="px-3 py-2 font-bold">${p.seat_number}</td>
                    <td class="px-3 py-2 font-semibold text-slate-800">${p.passenger_name}</td>
                    <td class="px-3 py-2">${p.mobile}</td>
                    <td class="px-3 py-2">${p.pickup_point}</td>
                    <td class="px-3 py-2">${p.drop_point}</td>
                    <td class="px-3 py-2">${p.booking ? paymentStatusBadge(p.booking.payment_status) : '-'}</td>
                    <td class="px-3 py-2">
                        <select class="td-boarding-sel px-2 py-1 border border-slate-300 rounded text-xs" data-pid="${p.id}">
                            <option value="pending" ${p.boarding_status === 'pending' ? 'selected' : ''}>Pending</option>
                            <option value="boarded" ${p.boarding_status === 'boarded' ? 'selected' : ''}>Boarded</option>
                            <option value="dropped" ${p.boarding_status === 'dropped' ? 'selected' : ''}>Dropped</option>
                            <option value="no_show" ${p.boarding_status === 'no_show' ? 'selected' : ''}>No Show</option>
                        </select>
                    </td>
                </tr>`;
            });
            $('#td_passengers_tbody').html(pHtml || '<tr><td colspan="7" class="px-3 py-6 text-center text-slate-400">No passengers on manifest.</td></tr>');

            $('#td_btn_print_pax').attr('href', `{{ url('panel/daily-rides/trips') }}/${t.id}/passengers/pdf?print=1`);
            $('#td_btn_pdf_pax').attr('href', `{{ url('panel/daily-rides/trips') }}/${t.id}/passengers/pdf`);
            $('#td_btn_excel_pax').attr('href', `{{ url('panel/daily-rides/trips') }}/${t.id}/passengers/excel`);

            // Populate modify trip form
            $('#mt_trip_id').val(t.id);
            $('#mt_vehicle_id').val(t.physical_vehicle_id);
            $('#mt_driver_id').val(t.driver_id || '');
            $('#mt_status').val(t.trip_status);
            $('#mt_dep_time').val(String(t.departure_time).substring(0, 5));
            $('#mt_arr_time').val(String(t.arrival_time).substring(0, 5));
            $('#mt_fare').val(t.fare_per_seat);
            $('#mt_reason').val('');
            $('#mt_affected_preview').addClass('hidden').empty();

            $('.td-subtab').removeClass('border-blue-600 text-blue-600').addClass('border-transparent text-slate-600');
            $(`.td-subtab[data-sub="${defaultSubtab}"]`).addClass('border-blue-600 text-blue-600').removeClass('border-transparent text-slate-600');
            $('.td-subpane').addClass('hidden');
            $(`#td-sub-${defaultSubtab}`).removeClass('hidden');

            $('#modalTripDetails').removeClass('hidden').addClass('flex');
            renderTripDetailMap(t.route);
        });
    };

    $(document).on('click', '.tr-view-btn', function() { openTripDetails($(this).data('id')); });
    $(document).on('click', '.td-subtab', function() {
        const sub = $(this).data('sub');
        $('.td-subtab').removeClass('border-blue-600 text-blue-600').addClass('border-transparent text-slate-600');
        $(this).addClass('border-blue-600 text-blue-600').removeClass('border-transparent text-slate-600');
        $('.td-subpane').addClass('hidden');
        $(`#td-sub-${sub}`).removeClass('hidden');
    });

    $(document).on('change', '.td-boarding-sel', function() {
        const pid = $(this).data('pid');
        const st = $(this).val();
        $.post(`{{ url('panel/daily-rides/passengers') }}/${pid}/boarding`, { _token: CSRF, boarding_status: st }, function(res) {
            $.toastr.success(res.message);
        }).fail(xhr => showErr(xhr));
    });

    $('#btnPreviewAffected').on('click', function() {
        const tid = $('#mt_trip_id').val();
        $.get(`{{ url('panel/daily-rides/trips') }}/${tid}/preview-affected`, { replacement_vehicle_id: $('#mt_vehicle_id').val() }, function(res) {
            if (!res.success) return;
            const p = res.preview;
            let html = `<div><strong>Affected Bookings:</strong> ${p.affected_bookings_count} (${p.affected_passengers_count} passengers) | <strong>Booked Seats:</strong> ${p.booked_seats.join(', ') || 'None'}</div>`;
            if (p.compatibility.warnings && p.compatibility.warnings.length) {
                html += `<div class="mt-1 text-red-700 font-semibold">${p.compatibility.warnings.join('<br>')}</div>`;
            } else {
                html += `<div class="mt-1 text-emerald-700 font-semibold">Replacement vehicle capacity &amp; seat layout are compatible.</div>`;
            }
            $('#mt_affected_preview').removeClass('hidden').html(html);
        });
    });

    $('#formModifyTrip').on('submit', function(e) {
        e.preventDefault();
        const tid = $('#mt_trip_id').val();
        $.post(`{{ url('panel/daily-rides/trips') }}/${tid}/modify`, {
            _token: CSRF,
            physical_vehicle_id: $('#mt_vehicle_id').val(),
            driver_id: $('#mt_driver_id').val() || null,
            departure_time: $('#mt_dep_time').val(),
            arrival_time: $('#mt_arr_time').val(),
            fare_per_seat: $('#mt_fare').val(),
            trip_status: $('#mt_status').val(),
            reason: $('#mt_reason').val()
        }, function(res) {
            if (res.success) {
                $.toastr.success(res.message);
                openTripDetails(tid);
                loadTrips();
                refreshSummary();
            }
        }).fail(xhr => showErr(xhr, 'Failed to modify trip.'));
    });

    // ================= 4. WEEKLY CALENDAR TAB =================
    function loadCalendar() {
        $('#calendarGridWrap').html('<div class="w-full h-1 bg-slate-100 overflow-hidden"><div class="h-full w-2/3 bg-gradient-to-r from-blue-600 via-indigo-500 to-emerald-500 animate-pulse"></div></div><div class="p-8 text-center text-xs text-slate-500"><i class="fas fa-spinner fa-spin text-blue-600 mr-1.5"></i>Loading weekly calendar...</div>');
        $.get('{{ route("dailyRides.calendar") }}', {
            date: $('#flt_cal_date').val(),
            route_id: $('#flt_cal_route').val(),
            physical_vehicle_id: $('#flt_cal_vehicle').val(),
        }, function(res) {
            if (!res.success) return;
            const days = res.days || [];
            const slots = res.time_slots || [];
            const trips = res.trips || [];

            if (!slots.length) {
                $('#calendarGridWrap').html('<div class="p-8 text-center text-slate-400">No scheduled trips for this week.</div>');
                return;
            }

            let html = '<table class="w-full text-left border-collapse text-xs"><thead class="bg-slate-50 border-b border-slate-200"><tr><th class="px-3 py-2.5 w-24">Time</th>';
            days.forEach(d => {
                html += `<th class="px-2.5 py-2.5 min-w-[145px] ${d.is_today ? 'bg-blue-50 text-blue-800' : ''}">${d.label} <span class="font-normal text-slate-500">${d.display}</span></th>`;
            });
            html += '</tr></thead><tbody class="divide-y divide-slate-100">';

            slots.forEach(slot => {
                html += `<tr><td class="px-3 py-2.5 font-bold text-slate-700 bg-slate-50/50 align-top whitespace-nowrap">${fmtTime(slot)}</td>`;
                days.forEach(d => {
                    const cellTrips = trips.filter(t => t.journey_date === d.date && String(t.departure_time).substring(0, 5) === slot);
                    html += '<td class="px-2 py-2 align-top space-y-1.5">';
                    cellTrips.forEach(ct => {
                        const clr = ct.trip_status === 'cancelled' ? 'border-red-300 bg-red-50' : (ct.trip_status === 'completed' ? 'border-emerald-300 bg-emerald-50' : 'border-blue-200 bg-blue-50/70');
                        html += `
                            <div class="cal-trip-card p-2 rounded-lg border cursor-pointer hover:shadow-xs transition ${clr}" data-id="${ct.id}">
                                <div class="font-bold text-slate-800 truncate">${ct.route ? ct.route.route_name : ct.trip_code}</div>
                                <div class="text-[11px] text-slate-600">${ct.physical_vehicle ? ct.physical_vehicle.registration_number : ''}</div>
                                <div class="flex items-center justify-between mt-1 text-[11px]">
                                    <span class="font-semibold">${ct.booked_seats_count}/${ct.total_passenger_seats} seats</span>
                                    <span>${tripStatusBadge(ct.trip_status)}</span>
                                </div>
                            </div>
                        `;
                    });
                    html += '</td>';
                });
                html += '</tr>';
            });
            html += '</tbody></table>';
            $('#calendarGridWrap').html(html);
        });
    }

    $(document).on('click', '.cal-trip-card', function() { openTripDetails($(this).data('id')); });
    $('#flt_cal_date, #flt_cal_route, #flt_cal_vehicle').on('change', loadCalendar);
    $('#btnCalToday').on('click', function() {
        $('#flt_cal_date').val('{{ now(config("daily_rides.timezone", "Asia/Kolkata"))->format("Y-m-d") }}');
        loadCalendar();
    });
    $('#btnCalPrev').on('click', function() {
        const d = new Date($('#flt_cal_date').val());
        d.setDate(d.getDate() - 7);
        $('#flt_cal_date').val(d.toISOString().slice(0, 10));
        loadCalendar();
    });
    $('#btnCalNext').on('click', function() {
        const d = new Date($('#flt_cal_date').val());
        d.setDate(d.getDate() + 7);
        $('#flt_cal_date').val(d.toISOString().slice(0, 10));
        loadCalendar();
    });

    // ================= 5. ADMIN SEAT BOOKING MODAL =================
    function openBookSeatModal(prefill = {}) {
        bkTripData = null;
        bkSelectedSeats = [];
        bkHoldToken = null;
        $('#bk_workspace').addClass('hidden');
        $('#bk_hold_banner').addClass('hidden');
        $('#bk_customer_id').val('');
        $('#bk_cust_name, #bk_cust_mobile, #bk_cust_search, #bk_tx_id').val('');
        $('#bk_cust_results').addClass('hidden').empty();

        if (prefill.route_id) $('#bk_route_id').val(prefill.route_id);
        if (prefill.date) $('#bk_date').val(prefill.date);
        $('#modalBookSeat').removeClass('hidden').addClass('flex');

        if ($('#bk_route_id').val() && $('#bk_date').val()) {
            fetchAvailableTripsForBooking(prefill.id || null);
        }
    }

    $('#btnOpenBookSeat').on('click', () => openBookSeatModal());
    $(document).on('click', '.tr-book-btn', function() { openBookSeatModal($(this).data('trip')); });
    $('#td_book_seat_btn').on('click', function() {
        if (!currentTripDetail) return;
        $('#modalTripDetails').addClass('hidden').removeClass('flex');
        openBookSeatModal({ id: currentTripDetail.id, route_id: currentTripDetail.route_id, date: currentTripDetail.journey_date });
    });

    function fetchAvailableTripsForBooking(preselectTripId = null) {
        const rId = $('#bk_route_id').val();
        const dt = $('#bk_date').val();
        if (!rId || !dt) return;

        $.get('{{ route("dailyRides.booking.availableTrips") }}', { route_id: rId, journey_date: dt }, function(res) {
            let opts = '<option value="">-- Select Trip Timing --</option>';
            (res.trips || []).forEach(t => {
                opts += `<option value="${t.id}">${fmtTime(t.departure_time)} — ${t.physical_vehicle?.registration_number || ''} (${t.available_seats_count} seats left · ₹${t.fare_per_seat})</option>`;
            });
            $('#bk_trip_id').html(opts);
            if (preselectTripId) {
                $('#bk_trip_id').val(preselectTripId).trigger('change');
            }
        });
    }

    $('#bk_route_id, #bk_date').on('change', () => fetchAvailableTripsForBooking());

    $('#bk_trip_id').on('change', function() {
        const tid = $(this).val();
        if (!tid) {
            $('#bk_workspace').addClass('hidden');
            return;
        }
        $.get(`{{ url('panel/daily-rides/trips') }}/${tid}`, function(res) {
            if (!res.success || !res.trip) return;
            bkTripData = res.trip;
            bkSelectedSeats = [];
            bkHoldToken = null;
            $('#bk_hold_banner').addClass('hidden');

            $('#bk_vehicle_info').html(`
                <div class="font-bold text-slate-800">${bkTripData.physical_vehicle?.car?.car_name || ''} — ${bkTripData.physical_vehicle?.registration_number || ''}</div>
                <div class="text-slate-500 mt-0.5">Departure: ${fmtTime(bkTripData.departure_time)} | Fare: <strong>${fmtMoney(bkTripData.fare_per_seat)}</strong>/seat | Available: <strong class="text-emerald-700">${bkTripData.available_seats_count}</strong></div>
            `);

            // Populate stops dropdowns
            const stops = bkTripData.route?.stops || [];
            let pOpts = `<option value="">${bkTripData.route?.from_location || 'Start'} (Origin)</option>`;
            let dOpts = `<option value="">${bkTripData.route?.to_location || 'End'} (Destination)</option>`;
            stops.forEach(s => {
                if (s.pickup_allowed) pOpts += `<option value="${s.id}">${s.stop_name}</option>`;
                if (s.drop_allowed) dOpts += `<option value="${s.id}">${s.stop_name}</option>`;
            });
            $('#bk_pickup_stop').html(pOpts);
            $('#bk_drop_stop').html(dOpts);

            renderBookingSeatMapAndSummary();
            $('#bk_workspace').removeClass('hidden');
        });
    });

    function renderBookingSeatMapAndSummary() {
        if (!bkTripData) return;
        renderSeatMapGrid('#bk_seat_map', bkTripData.seat_layout || bkTripData.physical_vehicle?.seat_layout, bkTripData.seats, true, bkSelectedSeats);

        $('#bk_summary_seats').text(bkSelectedSeats.length ? bkSelectedSeats.join(', ') : 'None');
        const total = (bkTripData.fare_per_seat || 0) * bkSelectedSeats.length;
        $('#bk_summary_fare').text(total.toFixed(2));

        if (!bkSelectedSeats.length) {
            $('#bk_passengers_wrap').html('<p class="text-xs text-slate-400">Select seats from the layout on the left to enter passenger details.</p>');
            return;
        }

        const cName = $('#bk_cust_name').val();
        const cMobile = $('#bk_cust_mobile').val();
        let html = '';
        bkSelectedSeats.forEach((sNo, idx) => {
            html += `
                <div class="bk-pax-row grid grid-cols-1 sm:grid-cols-12 gap-2 items-center bg-slate-50 p-2 rounded-lg border border-slate-200" data-seat="${sNo}">
                    <div class="sm:col-span-2 font-bold text-blue-700 text-xs">Seat ${sNo}</div>
                    <div class="sm:col-span-4"><input type="text" class="pax-name w-full px-2 py-1 bg-white border border-slate-300 rounded text-xs" placeholder="Passenger name *" value="${idx === 0 ? cName : ''}"></div>
                    <div class="sm:col-span-3"><input type="text" class="pax-mobile w-full px-2 py-1 bg-white border border-slate-300 rounded text-xs" placeholder="Mobile *" value="${idx === 0 ? cMobile : ''}"></div>
                    <div class="sm:col-span-1"><input type="number" class="pax-age w-full px-1.5 py-1 bg-white border border-slate-300 rounded text-xs" placeholder="Age"></div>
                    <div class="sm:col-span-2">
                        <select class="pax-gender w-full px-1.5 py-1 bg-white border border-slate-300 rounded text-xs">
                            <option value="">Gender</option>
                            <option value="male">Male</option>
                            <option value="female">Female</option>
                            <option value="other">Other</option>
                        </select>
                    </div>
                </div>
            `;
        });
        $('#bk_passengers_wrap').html(html);
    }

    $(document).on('click', '.bk-seat-cell', function() {
        const seatNo = $(this).data('seat');
        if (bkSelectedSeats.includes(seatNo)) {
            bkSelectedSeats = bkSelectedSeats.filter(x => x !== seatNo);
        } else {
            bkSelectedSeats.push(seatNo);
        }
        renderBookingSeatMapAndSummary();
    });

    $('#bk_hold_btn').on('click', function() {
        if (!bkTripData || !bkSelectedSeats.length) {
            $.toastr.warning('Select at least one seat first.');
            return;
        }
        $.post('{{ route("dailyRides.booking.hold") }}', {
            _token: CSRF,
            trip_id: bkTripData.id,
            seat_numbers: bkSelectedSeats
        }, function(res) {
            if (res.success && res.hold) {
                bkHoldToken = res.hold.hold_token;
                $('#bk_hold_banner').removeClass('hidden').text(`Seats ${bkSelectedSeats.join(', ')} temporarily held for ${res.hold.hold_minutes} mins (Token: ${bkHoldToken}).`);
                $.toastr.success('Seats locked temporarily.');
            }
        }).fail(xhr => showErr(xhr, 'Unable to hold seats.'));
    });

    $('#bk_cust_search_btn').on('click', function() {
        $.get('{{ route("dailyRides.customers.search") }}', { q: $('#bk_cust_search').val() }, function(res) {
            const list = res.customers || [];
            if (!list.length) {
                $('#bk_cust_results').removeClass('hidden').html('<div class="p-2 text-slate-400">No existing customer found. Enter details below to auto-register.</div>');
                return;
            }
            let html = '';
            list.forEach(c => {
                html += `<button type="button" class="bk-pick-cust w-full text-left px-3 py-1.5 hover:bg-blue-50 flex justify-between" data-cust='${JSON.stringify(c)}'>
                    <span class="font-semibold text-slate-800">${c.name}</span>
                    <span class="text-slate-500">${c.mobile}</span>
                </button>`;
            });
            $('#bk_cust_results').removeClass('hidden').html(html);
        });
    });

    $(document).on('click', '.bk-pick-cust', function() {
        const c = $(this).data('cust');
        $('#bk_customer_id').val(c.id);
        $('#bk_cust_name').val(c.name);
        $('#bk_cust_mobile').val(c.mobile);
        $('#bk_cust_results').addClass('hidden');
        renderBookingSeatMapAndSummary();
    });

    $('#bk_confirm_btn').on('click', function() {
        if (!bkTripData || !bkSelectedSeats.length) {
            $.toastr.error('Please select trip and seat(s).');
            return;
        }
        const custName = $('#bk_cust_name').val().trim();
        const custMobile = $('#bk_cust_mobile').val().trim();
        if (!custName || !custMobile) {
            $.toastr.error('Customer name and mobile are required.');
            return;
        }

        const passengers = [];
        $('#bk_passengers_wrap .bk-pax-row').each(function() {
            passengers.push({
                seat_number: $(this).data('seat'),
                passenger_name: $(this).find('.pax-name').val().trim() || custName,
                mobile: $(this).find('.pax-mobile').val().trim() || custMobile,
                age: $(this).find('.pax-age').val() || null,
                gender: $(this).find('.pax-gender').val() || null,
            });
        });

        $.post('{{ route("dailyRides.bookings.store") }}', {
            _token: CSRF,
            trip_id: bkTripData.id,
            hold_token: bkHoldToken,
            customer_id: $('#bk_customer_id').val() || null,
            customer_name: custName,
            customer_mobile: custMobile,
            pickup_stop_id: $('#bk_pickup_stop').val() || null,
            drop_stop_id: $('#bk_drop_stop').val() || null,
            pickup_point: $('#bk_pickup_stop option:selected').text().replace(' (Origin)', ''),
            drop_point: $('#bk_drop_stop option:selected').text().replace(' (Destination)', ''),
            seat_numbers: bkSelectedSeats,
            passengers: passengers,
            booking_source: $('#bk_source').val(),
            payment_method: $('#bk_payment_method').val(),
            payment_status: $('#bk_payment_status').val(),
            transaction_id: $('#bk_tx_id').val() || null,
        }, function(res) {
            if (res.success && res.booking) {
                $.toastr.success(res.message);
                $('#modalBookSeat').addClass('hidden').removeClass('flex');
                loadTrips();
                loadBookings();
                refreshSummary();
                openBookingDetailModal(res.booking.id);
            }
        }).fail(xhr => showErr(xhr, 'Failed to confirm booking.'));
    });

    // ================= 6. BOOKINGS TAB & ACTIONS =================
    function loadBookings() {
        renderLoadingRow($('#tbodyBookings'), 12, 'Loading bookings...');
        $.get('{{ route("dailyRides.bookings.list") }}', {
            search: $('#flt_bkg_search').val(),
            journey_date: $('#flt_bkg_date').val(),
            route_id: $('#flt_bkg_route').val(),
            booking_status: $('#flt_bkg_status').val(),
            payment_status: $('#flt_bkg_pay_status').val(),
        }, function(res) {
            if (!res.success) return;
            const rows = res.bookings || [];
            if (!rows.length) {
                $('#tbodyBookings').html('<tr><td colspan="12" class="px-4 py-8 text-center text-slate-400">No seat bookings found.</td></tr>');
                return;
            }
            let html = '';
            rows.forEach(b => {
                html += `
                    <tr class="hover:bg-slate-50">
                        <td class="px-3 py-2.5 font-bold text-blue-600">${b.booking_number}</td>
                        <td class="px-3 py-2.5 font-semibold text-slate-800">${b.customer_name}</td>
                        <td class="px-3 py-2.5">${b.customer_mobile}</td>
                        <td class="px-3 py-2.5">${b.trip?.route?.route_name || '-'}</td>
                        <td class="px-3 py-2.5 whitespace-nowrap">${b.trip?.journey_date || '-'} · ${fmtTime(b.trip?.departure_time)}</td>
                        <td class="px-3 py-2.5 font-bold">${(b.seat_numbers_json || []).join(', ')}</td>
                        <td class="px-3 py-2.5 text-center">${b.passenger_count}</td>
                        <td class="px-3 py-2.5 text-right font-semibold">${fmtMoney(b.total_fare)}</td>
                        <td class="px-3 py-2.5 uppercase text-[11px]">${b.booking_source}</td>
                        <td class="px-3 py-2.5">${paymentStatusBadge(b.payment_status)}</td>
                        <td class="px-3 py-2.5">${bookingStatusBadge(b.booking_status)}</td>
                        <td class="px-3 py-2.5 text-right space-x-1 whitespace-nowrap">
                            <button type="button" class="bk-view-btn px-2 py-1 bg-blue-600 hover:bg-blue-700 text-white rounded text-[11px] font-semibold" data-id="${b.id}">View</button>
                            <a href="{{ url('panel/daily-rides/bookings') }}/${b.id}/ticket-pdf" class="px-2 py-1 bg-slate-700 hover:bg-slate-800 text-white rounded text-[11px] font-semibold inline-block">Ticket</a>
                            <a href="{{ url('panel/daily-rides/bookings') }}/${b.id}/ticket-pdf?print=1" target="_blank" class="px-2 py-1 bg-slate-200 hover:bg-slate-300 text-slate-800 rounded text-[11px] font-semibold inline-block">Print</a>
                        </td>
                    </tr>
                `;
            });
            $('#tbodyBookings').html(html);
        });
    }
    $('#btnFilterBookings').on('click', loadBookings);
    $('#btnClearBkgFilters').on('click', function() {
        $('#flt_bkg_search, #flt_bkg_date, #flt_bkg_route, #flt_bkg_status, #flt_bkg_pay_status').val('');
        loadBookings();
    });

    window.openBookingDetailModal = function(bookingId) {
        $.get(`{{ url('panel/daily-rides/bookings') }}/${bookingId}`, function(res) {
            if (!res.success || !res.booking) return;
            const b = res.booking;
            $('#bd_number').text(b.booking_number);
            const balance = Math.max(0, (b.total_fare || 0) - (b.paid_amount || 0));
            const availSeats = (b.trip?.seats || []).filter(s => s.status === 'available').map(s => s.seat_number);

            let paxRows = '';
            (b.passengers || []).forEach(p => {
                paxRows += `<tr><td class="px-2.5 py-1.5 font-bold">${p.seat_number}</td><td class="px-2.5 py-1.5">${p.passenger_name}</td><td class="px-2.5 py-1.5">${p.mobile}</td><td class="px-2.5 py-1.5">${p.pickup_point} → ${p.drop_point}</td><td class="px-2.5 py-1.5">${p.boarding_status}</td></tr>`;
            });

            let payRows = '';
            (b.payments || []).forEach(pm => {
                payRows += `<tr><td class="px-2.5 py-1.5 font-mono text-[11px]">${pm.receipt_number}</td><td class="px-2.5 py-1.5">${pm.is_refund ? '<span class="text-red-600 font-bold">REFUND</span>' : 'PAYMENT'}</td><td class="px-2.5 py-1.5">${pm.payment_method}</td><td class="px-2.5 py-1.5 font-bold">${fmtMoney(pm.amount)}</td><td class="px-2.5 py-1.5">${paymentStatusBadge(pm.payment_status)}</td></tr>`;
            });

            $('#bd_body').html(`
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5 bg-slate-50 p-3 rounded-lg border border-slate-200 text-xs">
                    <div><span class="text-slate-500">Customer:</span><div class="font-bold">${b.customer_name} (${b.customer_mobile})</div></div>
                    <div><span class="text-slate-500">Route &amp; Date:</span><div class="font-bold">${b.trip?.route?.route_name || '-'} (${b.trip?.journey_date || ''})</div></div>
                    <div><span class="text-slate-500">Seats:</span><div class="font-bold text-blue-700">${(b.seat_numbers_json || []).join(', ')}</div></div>
                    <div><span class="text-slate-500">Statuses:</span><div class="mt-0.5 space-x-1">${bookingStatusBadge(b.booking_status)} ${paymentStatusBadge(b.payment_status)}</div></div>
                    <div><span class="text-slate-500">Total Fare:</span><div class="font-bold">${fmtMoney(b.total_fare)}</div></div>
                    <div><span class="text-slate-500">Paid:</span><div class="font-bold text-emerald-700">${fmtMoney(b.paid_amount)}</div></div>
                    <div><span class="text-slate-500">Refunded:</span><div class="font-bold text-blue-700">${fmtMoney(b.refunded_amount)}</div></div>
                    <div><span class="text-slate-500">Balance Due:</span><div class="font-bold text-red-700">${fmtMoney(balance)}</div></div>
                </div>

                <div>
                    <h4 class="text-xs font-bold uppercase text-slate-700 mb-1.5">Passengers</h4>
                    <table class="w-full text-left text-xs border border-slate-200 rounded"><thead class="bg-slate-50 border-b"><tr><th class="px-2.5 py-1.5">Seat</th><th class="px-2.5 py-1.5">Name</th><th class="px-2.5 py-1.5">Mobile</th><th class="px-2.5 py-1.5">Segment</th><th class="px-2.5 py-1.5">Boarding</th></tr></thead><tbody class="divide-y">${paxRows}</tbody></table>
                </div>

                <div>
                    <h4 class="text-xs font-bold uppercase text-slate-700 mb-1.5">Payments &amp; Refunds Ledger</h4>
                    <table class="w-full text-left text-xs border border-slate-200 rounded"><thead class="bg-slate-50 border-b"><tr><th class="px-2.5 py-1.5">Receipt</th><th class="px-2.5 py-1.5">Type</th><th class="px-2.5 py-1.5">Method</th><th class="px-2.5 py-1.5">Amount</th><th class="px-2.5 py-1.5">Status</th></tr></thead><tbody class="divide-y">${payRows || '<tr><td colspan="5" class="px-2.5 py-3 text-center text-slate-400">No payment transactions yet.</td></tr>'}</tbody></table>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2 pt-3 border-t border-slate-200">
                    <div class="flex flex-wrap gap-1.5">
                        <a href="{{ url('panel/daily-rides/bookings') }}/${b.id}/ticket-pdf" class="px-3 py-1.5 bg-slate-800 text-white rounded-lg text-xs font-semibold">Download Ticket</a>
                        <a href="{{ url('panel/daily-rides/bookings') }}/${b.id}/ticket-pdf?print=1" target="_blank" class="px-3 py-1.5 bg-slate-200 text-slate-800 rounded-lg text-xs font-semibold">Print Ticket</a>
                        <button type="button" id="bd_resend_btn" data-id="${b.id}" class="px-3 py-1.5 bg-indigo-600 text-white rounded-lg text-xs font-semibold">Resend Confirmation</button>
                    </div>
                    <div class="flex flex-wrap gap-1.5">
                        ${b.booking_status !== 'cancelled' && availSeats.length >= b.passenger_count ? `<button type="button" id="bd_change_seat_btn" data-id="${b.id}" data-count="${b.passenger_count}" data-avail='${JSON.stringify(availSeats)}' class="px-3 py-1.5 bg-blue-600 text-white rounded-lg text-xs font-semibold">Change Seat</button>` : ''}
                        ${balance > 0 && b.booking_status !== 'cancelled' ? `<button type="button" id="bd_pay_btn" data-id="${b.id}" data-bal="${balance}" class="px-3 py-1.5 bg-emerald-600 text-white rounded-lg text-xs font-semibold">Record Payment</button>` : ''}
                        ${(b.paid_amount - b.refunded_amount) > 0 ? `<button type="button" id="bd_refund_btn" data-id="${b.id}" data-max="${(b.paid_amount - b.refunded_amount).toFixed(2)}" class="px-3 py-1.5 bg-amber-600 text-white rounded-lg text-xs font-semibold">Process Refund</button>` : ''}
                        ${b.booking_status !== 'cancelled' ? `<button type="button" id="bd_cancel_btn" data-id="${b.id}" class="px-3 py-1.5 bg-red-600 text-white rounded-lg text-xs font-semibold">Cancel Booking</button>` : ''}
                    </div>
                </div>
            `);
            $('#modalBookingDetail').removeClass('hidden').addClass('flex');
        });
    };

    $(document).on('click', '.bk-view-btn', function() { openBookingDetailModal($(this).data('id')); });

    $(document).on('click', '#bd_resend_btn', function() {
        const id = $(this).data('id');
        $.post(`{{ url('panel/daily-rides/bookings') }}/${id}/resend-confirmation`, { _token: CSRF }, res => $.toastr.success(res.message)).fail(xhr => showErr(xhr));
    });

    $(document).on('click', '#bd_pay_btn', function() {
        const id = $(this).data('id');
        const bal = $(this).data('bal');
        Swal.fire({
            title: 'Record Payment',
            html: `<input type="number" step="0.01" id="sw_pay_amt" class="swal2-input" value="${bal}">
                   <select id="sw_pay_mtd" class="swal2-input"><option value="cash">Cash</option><option value="upi">UPI</option><option value="online">Online</option></select>
                   <input type="text" id="sw_pay_tx" class="swal2-input" placeholder="Transaction Ref (optional)">`,
            showCancelButton: true,
            confirmButtonText: 'Record'
        }).then(r => {
            if (!r.isConfirmed) return;
            sbdLastClickedBtn = document.getElementById('bd_pay_btn');
            sbdLastClickTs = Date.now();
            $.post(`{{ url('panel/daily-rides/bookings') }}/${id}/payment`, {
                _token: CSRF,
                amount: $('#sw_pay_amt').val(),
                payment_method: $('#sw_pay_mtd').val(),
                transaction_id: $('#sw_pay_tx').val()
            }, function(res) {
                $.toastr.success(res.message);
                openBookingDetailModal(id);
                loadBookings();
                refreshSummary();
            }).fail(xhr => showErr(xhr));
        });
    });

    $(document).on('click', '#bd_refund_btn', function() {
        const id = $(this).data('id');
        const maxRef = $(this).data('max');
        Swal.fire({
            title: 'Process Refund',
            html: `<input type="number" step="0.01" id="sw_ref_amt" class="swal2-input" value="${maxRef}" max="${maxRef}">
                   <input type="text" id="sw_ref_note" class="swal2-input" placeholder="Refund reason / note">`,
            showCancelButton: true,
            confirmButtonText: 'Refund'
        }).then(r => {
            if (!r.isConfirmed) return;
            sbdLastClickedBtn = document.getElementById('bd_refund_btn');
            sbdLastClickTs = Date.now();
            $.post(`{{ url('panel/daily-rides/bookings') }}/${id}/refund`, {
                _token: CSRF,
                amount: $('#sw_ref_amt').val(),
                notes: $('#sw_ref_note').val()
            }, function(res) {
                $.toastr.success(res.message);
                openBookingDetailModal(id);
                loadBookings();
                refreshSummary();
            }).fail(xhr => showErr(xhr));
        });
    });

    $(document).on('click', '#bd_change_seat_btn', function() {
        const id = $(this).data('id');
        const count = $(this).data('count');
        const avail = $(this).data('avail') || [];
        Swal.fire({
            title: `Change Seat(s) — Pick ${count}`,
            html: `<p class="text-xs mb-2">Available seats: <strong>${avail.join(', ')}</strong></p>
                   <input type="text" id="sw_new_seats" class="swal2-input" placeholder="Comma separated e.g. ${avail.slice(0, count).join(', ')}">`,
            showCancelButton: true,
            confirmButtonText: 'Update Seats'
        }).then(r => {
            if (!r.isConfirmed) return;
            sbdLastClickedBtn = document.getElementById('bd_change_seat_btn');
            sbdLastClickTs = Date.now();
            const list = ($('#sw_new_seats').val() || '').split(',').map(s => s.trim().toUpperCase()).filter(Boolean);
            $.post(`{{ url('panel/daily-rides/bookings') }}/${id}/change-seats`, { _token: CSRF, seat_numbers: list }, function(res) {
                $.toastr.success(res.message);
                openBookingDetailModal(id);
                loadBookings();
            }).fail(xhr => showErr(xhr));
        });
    });

    $(document).on('click', '#bd_cancel_btn', function() {
        const id = $(this).data('id');
        Swal.fire({
            title: 'Cancel Booking?',
            input: 'text',
            inputPlaceholder: 'Cancellation reason (optional)',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Yes, Cancel Booking'
        }).then(r => {
            if (!r.isConfirmed) return;
            sbdLastClickedBtn = document.getElementById('bd_cancel_btn');
            sbdLastClickTs = Date.now();
            $.post(`{{ url('panel/daily-rides/bookings') }}/${id}/cancel`, { _token: CSRF, reason: r.value || '' }, function(res) {
                $.toastr.success(res.message);
                openBookingDetailModal(id);
                loadBookings();
                loadTrips();
                refreshSummary();
            }).fail(xhr => showErr(xhr));
        });
    });

    // ================= 7. REPORTS TAB =================
    function loadReports() {
        $('#reportsSummaryGrid').html('<div class="col-span-full bg-white border border-slate-200 rounded-lg overflow-hidden"><div class="h-1 w-full bg-slate-100"><div class="h-full w-2/3 bg-gradient-to-r from-blue-600 via-indigo-500 to-emerald-500 animate-pulse"></div></div><div class="p-4 text-center text-xs text-slate-500"><i class="fas fa-spinner fa-spin text-blue-600 mr-1.5"></i>Generating report...</div></div>');
        $.get('{{ route("dailyRides.reports") }}', {
            start_date: $('#flt_rep_start').val(),
            end_date: $('#flt_rep_end').val(),
            route_id: $('#flt_rep_route').val(),
        }, function(res) {
            if (!res.success || !res.report) return;
            const s = res.report.summary;
            const cards = [
                ['Daily Bookings', s.daily_bookings, 'text-slate-900'],
                ['Monthly Bookings', s.monthly_bookings, 'text-blue-600'],
                ['Total Trips', `${s.total_trips} (${s.completed_trips} done / ${s.cancelled_trips} canc.)`, 'text-slate-900'],
                ['Passengers', s.passenger_count, 'text-slate-900'],
                ['Seat Occupancy', `${s.seat_occupancy_percentage}%`, 'text-emerald-700'],
                ['Cash Collection', fmtMoney(s.cash_collection), 'text-emerald-700'],
                ['Online Payments', fmtMoney(s.online_payments), 'text-blue-700'],
                ['Pending Payments', fmtMoney(s.pending_payments), 'text-amber-700'],
                ['Refund Amounts', fmtMoney(s.refund_amounts), 'text-red-700'],
            ];

            let cHtml = '';
            cards.forEach(([lbl, val, cls]) => {
                cHtml += `<div class="bg-white border border-slate-200 rounded-lg p-3"><div class="text-[10px] font-bold uppercase text-slate-500">${lbl}</div><div class="text-sm font-bold ${cls} mt-1">${val}</div></div>`;
            });
            $('#reportsSummaryGrid').html(cHtml);

            let rHtml = '';
            (res.report.route_revenue || []).forEach(r => {
                rHtml += `<tr><td class="px-3 py-2 font-semibold">${r.route_name}</td><td class="px-3 py-2 text-center">${r.trips}</td><td class="px-3 py-2 text-center">${r.seats}</td><td class="px-3 py-2 text-right font-bold">${fmtMoney(r.revenue)}</td></tr>`;
            });
            $('#tbodyRepRoute').html(rHtml || '<tr><td colspan="4" class="px-3 py-5 text-center text-slate-400">No route data.</td></tr>');

            let vHtml = '';
            (res.report.vehicle_revenue || []).forEach(v => {
                vHtml += `<tr><td class="px-3 py-2 font-semibold">${v.registration_number}</td><td class="px-3 py-2">${v.car_name}</td><td class="px-3 py-2 text-center">${v.trips}</td><td class="px-3 py-2 text-center">${v.seats}</td><td class="px-3 py-2 text-right font-bold">${fmtMoney(v.revenue)}</td></tr>`;
            });
            $('#tbodyRepVehicle').html(vHtml || '<tr><td colspan="5" class="px-3 py-5 text-center text-slate-400">No vehicle data.</td></tr>');
        });
    }

    $('#btnLoadReports').on('click', loadReports);
    $('#btnExportRepExcel').on('click', function() {
        const qs = $.param({ start_date: $('#flt_rep_start').val(), end_date: $('#flt_rep_end').val(), route_id: $('#flt_rep_route').val() });
        window.location.href = `{{ route('dailyRides.reports.excel') }}?${qs}`;
    });
    $('#btnExportRepPdf').on('click', function() {
        const qs = $.param({ start_date: $('#flt_rep_start').val(), end_date: $('#flt_rep_end').val(), route_id: $('#flt_rep_route').val() });
        window.location.href = `{{ route('dailyRides.reports.pdf') }}?${qs}`;
    });
});
</script>
