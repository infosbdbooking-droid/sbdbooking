$(document).ready(function () {
    /**
     * Helper to show toast using the custom toastr plugin
     */
    function showToast(title, message, type = "info") {
        if ($.toastr && typeof $.toastr[type] === 'function') {
            $.toastr[type](message, title);
        } else {
            console.error("Toastr helper failed:", { title, message, type });
            // Fallback to simple alert if toastr fails
            alert(title + ": " + message);
        }
    }

    // =====================================================
    // LOAD DYNAMIC SETTINGS (LOGO, CONTACT, SOCIAL)
    // =====================================================
    (function loadDynamicSettings() {
        // Use API_BASE_URL from Flask template (injected in footer)
        const apiBaseUrl = window.API_BASE_URL;
        
        console.log("🔍 Starting logo load. API_BASE_URL:", apiBaseUrl);
        
        if (!apiBaseUrl) {
            console.error("❌ API_BASE_URL not found in window. Settings won't load.");
            return;
        }
        
        $.ajax({
            url: apiBaseUrl + "/settings",
            type: "GET",
            contentType: "application/json",
            xhrFields: {
                withCredentials: false
            },
            success: function (response) {
                console.log("✅ API Response received:", response);
                
                if (response.success && response.data) {
                    const settings = response.data;
                    console.log("✅ Logo URL from API:", settings.logo);

                    // Update Logo only if URL successfully loads
                    if (settings.logo) {
                        const probe = new Image();
                        probe.onload = function() {
                            $("#dynamicLogo").attr("src", settings.logo);
                        };
                        probe.src = settings.logo;
                    }

                    // Update Copyright
                    const year = new Date().getFullYear();
                    $("#copyrightYear").text(year);
                    if (settings.copyright) {
                        $("#copyrightText").text(settings.copyright);
                    }

                    // Update Contact Info
                    if ($("#contactInfo").length > 0) {
                        let contactHTML = '';
                        
                        if (settings.address) {
                            contactHTML += `
                                <li>
                                    <span class="mr-1">📍</span>
                                    <address class="not-italic">${settings.address}</address>
                                </li>
                            `;
                        }
                        
                        if (settings.contact) {
                            contactHTML += `
                                <li>
                                    <span class="mr-1">📞</span> 
                                    <a href="tel:${settings.contact}" class="hover:text-blue-600 transition">
                                        ${settings.contact}
                                    </a>
                                </li>
                            `;
                        }
                        
                        if (settings.email) {
                            contactHTML += `
                                <li>
                                    <span class="mr-1">✉️</span> 
                                    <a href="mailto:${settings.email}" class="hover:text-blue-600 transition">
                                        ${settings.email}
                                    </a>
                                </li>
                            `;
                        }

                        $("#contactInfo").html(contactHTML);
                    }

                    // Update Social Links
                    if ($("#socialLinks").length > 0) {
                        let socialHTML = '';
                        const socialLinks = [
                            { name: 'facebook', icon: 'fa-facebook-f', color: 'blue' },
                            { name: 'instagram', icon: 'fa-instagram', color: 'pink' }
                        ];

                        socialLinks.forEach(social => {
                            if (settings[social.name]) {
                                const hoverClass = social.color === 'pink' 
                                    ? 'hover:border-pink-600 hover:text-pink-600' 
                                    : 'hover:border-blue-600 hover:text-blue-600';
                                
                                socialHTML += `
                                    <li>
                                        <a href="${settings[social.name]}" target="_blank" aria-label="${social.name}"
                                            class="inline-flex h-8 w-8 items-center justify-center rounded-full border border-gray-200 ${hoverClass} transition">
                                            <i class="fab ${social.icon} text-sm"></i>
                                        </a>
                                    </li>
                                `;
                            }
                        });

                        if (socialHTML) {
                            $("#socialLinks").html(socialHTML);
                        }
                    }

                    console.log("✅ Settings loaded from:", apiBaseUrl);
                } else {
                    console.error("❌ No settings data received. Response:", response);
                }
            },
            error: function (xhr, status, error) {
                console.error("❌ FAILED to load settings from " + apiBaseUrl);
                console.error("   Status:", status);
                console.error("   Error:", error);
                console.error("   Response Status Code:", xhr.status);
                console.error("   Response Text:", xhr.responseText);
                console.error("   URL attempted:", apiBaseUrl + "/settings");
            }
        });
    })();

    // =====================================================
    // LOGIN MODAL (MOBILE + PASSWORD) + AUTH CHECK
    // ===================================================== 
    // =============================
    // CHECK LOGIN STATUS ON LOAD
    // ==============================
    (function checkLoginStatus() {
        const token = localStorage.getItem("customer_token");
        const userData = localStorage.getItem("customer_data");

        if (!token || !userData) {
            $("#openLogin").show();
            $("#userAvatar").hide();
            return;
        }
        const user = JSON.parse(userData);
        // Hide login button
        $("#openLogin").hide();
        // Show avatar
        $("#userAvatar").removeClass("hidden").show();
        // Profile image logic
        let profileImage = user.profile_photo;
        if (!profileImage) {
            profileImage = "/static/images/default-avatar.jpg";
        }
        $("#profileImage").attr("src", profileImage);

        // ✅ Pre-fill booking form fields (if they exist on the page)
        if ($("#custName").length > 0 && !$("#custName").val()) {
            $("#custName").val(user.name);
        }
        if ($("#custPhone").length > 0 && !$("#custPhone").val()) {
            $("#custPhone").val(user.mobile);
        }
    })();
    // ==============================
    // OPEN LOGIN MODAL (ONLY IF NOT LOGGED IN)
    // ==============================
    $("#openLogin").on("click", function () {
        const token = localStorage.getItem("customer_token");
        if (token) return; // already logged in

        $("#loginModal").removeClass("hidden");
    });
    // ==============================
    // CLOSE LOGIN MODAL
    // ==============================
    $("#closeLogin").on("click", function () {
        $("#loginModal").addClass("hidden");
    });
    // Prevent modal close when clicking inside
    $(".relative.bg-white").on("click", function (e) {
        e.stopPropagation();
    });
    // ==============================
    // LOGIN BUTTON CLICK
    // ==============================
    $("#loginBtn").on("click", function () {
        let mobile = $("#mobileInput").val().trim();
        let password = $("#passwordInput").val().trim();
        let name = $("#nameInput").val() ? $("#nameInput").val().trim() : "";

        if (mobile.length !== 10) {
            showToast("Error", "Enter a valid 10-digit mobile number", "error");
            return;
        }
        if (password.length < 6) {
            showToast("Error", "Password must be at least 6 characters", "error");
            return;
        }

        // If name field is visible but empty
        if ($("#nameInputWrapper").is(":visible") && !name) {
            showToast("Warning", "Please enter your full name to register", "warning");
            return;
        }

        const btn = $(this);
        const originalText = btn.text();
        btn.html('<i class="fas fa-spinner fa-spin mr-2"></i> Processing...').prop('disabled', true);

        $.ajax({
            url: "/login",
            type: "POST",
            contentType: "application/json",
            data: JSON.stringify({
                mobile: mobile,
                password: password,
                name: name
            }),
            success: function (res) {
                if (res.status === 2) {
                    // New User Detected -> Clean UI and ask for Name
                    $("#mobileInput").addClass("hidden").hide();
                    $("#passwordInput").addClass("hidden").hide();
                    $("#nameInputWrapper").removeClass("hidden").show();
                    
                    $("#loginSubtitle").text("Almost there! What should we call you?");
                    $("#loginBtn").text("Complete Registration");
                    
                    showToast("New User", "Please enter your name to finish setup.", "info");
                    btn.html("Complete Registration").prop('disabled', false);
                    return;
                }

                if (res.status !== 1) {
                    showToast("Login Failed", res.message || "Invalid credentials", "error");
                    btn.html(originalText).prop('disabled', false);
                    return;
                }

                // ✅ Store token & user data
                localStorage.setItem("customer_token", res.token);
                localStorage.setItem("customer_data", JSON.stringify(res.data));
                showToast("Success", res.message || "Registration Successful 🎉", "success");
                $("#loginModal").addClass("hidden");
                btn.html(originalText).prop('disabled', false);

                if (typeof window.sbdOnCustomerLoggedIn === 'function') {
                    window.sbdOnCustomerLoggedIn(res.data, res.token);
                    return;
                }

                setTimeout(() => {
                    location.reload();
                }, 800);
            },
            error: function () {
                showToast("Error", "Server error. Please try again.", "error");
                btn.html(originalText).prop('disabled', false);
            }
        });
    });
    // ==============================
    // USER AVATAR DROPDOWN
    // ==============================
    $("#userAvatar").on("click", function (e) {
        e.stopPropagation();
        $("#userDropdown").toggleClass("hidden");
    });
    $(document).on("click", function () {
        $("#userDropdown").addClass("hidden");
    });
    // ==============================
    // LOGOUT
    // ==============================
    $("#logoutBtn").on("click", function () {
        localStorage.removeItem("customer_token");
        localStorage.removeItem("customer_data");

        $.toastr.success("Logged out successfully");

        setTimeout(() => {
            location.reload();
        }, 500);
    });

    $("#datePicker").flatpickr({
        altInput: true,
        altFormat: "d M, Y",
        dateFormat: "Y-m-d",
        defaultDate: "today",
        minDate: "today",
        disableMobile: "true"
    });

    /* =====================================================
     GLOBAL MAP VARS
      ===================================================== */
    let map, directionsService, directionsRenderer;
    let pickupAutocomplete, dropAutocomplete;
    let pickupCircle = null;
    let dropCircle = null;

    /* =====================================================
       HELPERS
    ===================================================== */
    function getDistanceKm(lat1, lng1, lat2, lng2) {
        const R = 6371;
        const dLat = (lat2 - lat1) * Math.PI / 180;
        const dLng = (lng2 - lng1) * Math.PI / 180;
        const a =
            Math.sin(dLat / 2) ** 2 +
            Math.cos(lat1 * Math.PI / 180) *
            Math.cos(lat2 * Math.PI / 180) *
            Math.sin(dLng / 2) ** 2;
        return R * (2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a)));
    }

    function isSameLocation(lat1, lng1, lat2, lng2) {
        if (!lat1 || !lat2) return false;
        return (
            Math.abs(lat1 - lat2) < 0.0001 &&
            Math.abs(lng1 - lng2) < 0.0001
        );
    }

    let pickupBiasBounds = null;
    let returnPickupAuto = null;
    let returnDropAuto = null;
    const stopAutocompleteInstances = [];

    function getFrontendBiasCenter() {
        const pLat = parseFloat($("#pickup_lat").val()) || 0;
        const pLng = parseFloat($("#pickup_lng").val()) || 0;
        if (pLat && pLng) return { lat: pLat, lng: pLng };
        const dLat = parseFloat($("#drop_lat").val()) || 0;
        const dLng = parseFloat($("#drop_lng").val()) || 0;
        if (dLat && dLng) return { lat: dLat, lng: dLng };
        return null;
    }

    function getBiasBounds(ref) {
        if (!ref || typeof google === 'undefined' || !google.maps) return null;
        return new google.maps.LatLngBounds(
            { lat: ref.lat - 0.45, lng: ref.lng - 0.45 },
            { lat: ref.lat + 0.45, lng: ref.lng + 0.45 }
        );
    }

    function applyFrontendPickupBias(lat, lng) {
        if (!lat || !lng || typeof google === 'undefined' || !google.maps) return;
        pickupBiasBounds = getBiasBounds({ lat: lat, lng: lng });
        [dropAutocomplete, returnPickupAuto, returnDropAuto, ...stopAutocompleteInstances].forEach(ac => {
            if (ac && typeof ac.setBounds === 'function') {
                ac.setBounds(pickupBiasBounds);
            }
        });
    }

    function formatPlaceDisplay(place) {
        if (!place) return '';
        if (place.name && place.formatted_address) {
            return place.formatted_address.toLowerCase().includes(place.name.toLowerCase())
                ? place.formatted_address
                : place.name + ', ' + place.formatted_address;
        }
        return place.formatted_address || place.name || '';
    }

    function geocodeAddress(address, callback, onFail) {
        if (!address || !address.trim()) {
            if (onFail) onFail();
            return;
        }
        const ref = getFrontendBiasCenter();
        const biasBounds = getBiasBounds(ref);
        const geocoder = new google.maps.Geocoder();
        const geoRequest = { address: address, componentRestrictions: { country: "in" } };
        if (biasBounds) geoRequest.bounds = biasBounds;

        const finishWithPlaceSearch = (fallbackGeo) => {
            if (ref && map && google.maps.places && google.maps.places.PlacesService) {
                const ps = new google.maps.places.PlacesService(map);
                ps.findPlaceFromQuery({
                    query: address,
                    fields: ['geometry', 'formatted_address', 'name'],
                    locationBias: new google.maps.Circle({ center: ref, radius: 50000 })
                }, function (places, pStatus) {
                    if (pStatus === google.maps.places.PlacesServiceStatus.OK && places && places[0] && places[0].geometry) {
                        const pLat = places[0].geometry.location.lat();
                        const pLng = places[0].geometry.location.lng();
                        const pDist = getDistanceKm(ref.lat, ref.lng, pLat, pLng);
                        const pAddr = formatPlaceDisplay(places[0]);
                        const inIndia = !places[0].formatted_address || places[0].formatted_address.toLowerCase().includes('india');

                        if (inIndia && (!fallbackGeo || pDist < fallbackGeo.dist) && pDist <= 200) {
                            callback(pLat, pLng, pAddr);
                            return;
                        }
                    }
                    if (fallbackGeo) {
                        callback(fallbackGeo.lat, fallbackGeo.lng, fallbackGeo.addr);
                    } else if (onFail) {
                        onFail();
                    }
                });
                return;
            }
            if (fallbackGeo) {
                callback(fallbackGeo.lat, fallbackGeo.lng, fallbackGeo.addr);
            } else if (onFail) {
                onFail();
            }
        };

        geocoder.geocode(geoRequest, function (results, status) {
            let geoResult = null;
            if (status === "OK" && results[0]) {
                const lat = results[0].geometry.location.lat();
                const lng = results[0].geometry.location.lng();
                const dist = ref ? getDistanceKm(ref.lat, ref.lng, lat, lng) : 0;
                geoResult = { lat, lng, addr: results[0].formatted_address || address, dist };

                if (!ref || dist <= 100) {
                    callback(lat, lng, geoResult.addr);
                    return;
                }
            }
            finishWithPlaceSearch(geoResult);
        });
    }

    /* =====================================================
       TRIP BUTTON LOGIC
    ===================================================== */
    $(".tripBtn").on("click", function () {
        $(".tripBtn").removeClass("bg-gray-900 text-white");
        $(this).addClass("bg-gray-900 text-white");

        const tripType = $(this).data("trip");
        $("#trip_type").val(tripType);

        if (tripType === "round") {
            $("#returnBlock").removeClass("hidden");
            $("#returnLocationOption").removeClass("hidden");
        } else {
            resetReturnSection();
        }

        if ($("#pickup_lat").val() && $("#drop_lat").val()) {
            drawRoute();
        } else if (window.CAR_DATA) {
            renderFareBreakdown(window.CAR_DATA);
        }
    });
    /* =====================================================
       RETURN LOCATION RADIO
    ===================================================== */
    $("input[name='return_location_type']").on("change", function () {
        if ($(this).val() === "custom") {
            $("#customReturnLocation").removeClass("hidden");
            if ($("#pickup_lat").val() && $("#drop_lat").val()) {
                drawRoute();
            }
        } else {
            // SAME AS PICKUP & DROP SELECTED
            resetReturnSection(true);
            drawRoute(); // redraw straight B → A return logic
        }
    });

    /* =====================================================
       RESET RETURN SECTION (IMPORTANT FIX)
    ===================================================== */
    function resetReturnSection(keepTrip = false) {
        $("#customReturnLocation").addClass("hidden");

        $("#returnDate, #returnTime").val("");
        $("#return_pickup, #return_drop").val("");
        $("#return_pickup_lat, #return_pickup_lng").val("");
        $("#return_drop_lat, #return_drop_lng").val("");

        if (!keepTrip) {
            $("#returnBlock").addClass("hidden");
            $("#returnLocationOption").addClass("hidden");
            $("input[name='return_location_type'][value='same']").prop("checked", true);
        }

        $("#tripDetails").addClass("hidden").html("");

        if (pickupCircle) pickupCircle.setMap(null);
        if (dropCircle) dropCircle.setMap(null);
    }

    /* =====================================================
       MAP INIT
    ===================================================== */
    function initRouteMap() {
        const mapEl = document.getElementById("routeMap");
        if (!mapEl) return;
        
        map = new google.maps.Map(mapEl, {
            center: { lat: 28.6139, lng: 77.2090 },
            zoom: 11
        });

        directionsService = new google.maps.DirectionsService();
        directionsRenderer = new google.maps.DirectionsRenderer({
            map: map,
            suppressMarkers: false
        });
    }

    /* =====================================================
       MULTI-LOCATION STOPS (UBER STYLE)
    ===================================================== */
    function getActiveFrontendStops() {
        const stops = [];
        $("#stopsContainer .stop-row").each(function () {
            const row = $(this);
            const address = row.find(".stop-input").val()?.trim() || "";
            const lat = parseFloat(row.find(".stop-lat").val()) || 0;
            const lng = parseFloat(row.find(".stop-lng").val()) || 0;
            if (address) {
                stops.push({ address, lat, lng, row: row });
            }
        });
        return stops;
    }

    function updateStopsUI() {
        const count = $("#stopsContainer .stop-row").length;
        if (count > 0) {
            $("#stopsContainer").removeClass("hidden");
            $("#stopsCountBadge").removeClass("hidden").text(count);
        } else {
            $("#stopsContainer").addClass("hidden");
            $("#stopsCountBadge").addClass("hidden").text("0");
        }

        // Re-index stops label
        $("#stopsContainer .stop-row").each(function (idx) {
            const index = idx + 1;
            $(this).find(".stop-index-badge").text(index);
            $(this).find(".stop-input").attr("placeholder", `Add Stop ${index} (via location)...`);
            $(this).find(".remove-stop-btn").attr("title", `Remove Stop ${index}`);
        });

        if (count >= 5) {
            $("#addStopBtn").prop("disabled", true).addClass("opacity-50 cursor-not-allowed");
        } else {
            $("#addStopBtn").prop("disabled", false).removeClass("opacity-50 cursor-not-allowed");
        }
    }

    function addStopRow(initialAddress = "", initialLat = 0, initialLng = 0, skipAutoGeocode = false) {
        const currentCount = $("#stopsContainer .stop-row").length;
        if (currentCount >= 5) {
            if (typeof showToast === "function") {
                showToast("Limit Reached", "Maximum 5 intermediate stops allowed.", "warning");
            } else {
                alert("Maximum 5 intermediate stops allowed.");
            }
            return;
        }

        const index = currentCount + 1;
        const rowId = "stop_row_" + Date.now() + "_" + Math.floor(Math.random() * 1000);
        const inputId = "stop_input_" + Date.now() + "_" + Math.floor(Math.random() * 1000);

        const html = `
            <div id="${rowId}" class="stop-row relative flex items-center gap-2 bg-amber-50/70 hover:bg-amber-50/90 border border-amber-200/90 rounded-xl p-2 transition-all shadow-2xs group">
               <div class="flex items-center justify-center w-6 h-6 rounded-full bg-amber-500 text-white font-bold text-[10px] shadow-xs shrink-0 ring-2 ring-amber-100">
                  <span class="stop-index-badge">${index}</span>
               </div>
               <div class="relative flex-1 min-w-0">
                  <input type="text" id="${inputId}" class="stop-input w-full rounded-lg border border-amber-200/90 bg-white px-3 py-1.5 text-xs font-semibold text-gray-800 placeholder:text-gray-400 placeholder:font-normal focus:ring-2 focus:ring-amber-500 focus:border-amber-500 transition-all shadow-2xs" 
                     placeholder="Add Stop ${index} (via location)..." value="${initialAddress}">
                  <input type="hidden" class="stop-lat" value="${initialLat}">
                  <input type="hidden" class="stop-lng" value="${initialLng}">
               </div>
               <button type="button" class="remove-stop-btn text-gray-400 hover:text-red-600 hover:bg-red-50 w-7 h-7 rounded-lg flex items-center justify-center transition-all shrink-0" title="Remove Stop ${index}">
                  <i class="fa-solid fa-xmark text-sm font-bold"></i>
               </button>
            </div>
        `;

        $("#stopsContainer").append(html);
        updateStopsUI();

        // Attach Google Autocomplete
        const inputEl = document.getElementById(inputId);
        function initStopAutocomplete() {
            if (!inputEl) return;
            if (typeof google !== 'undefined' && google.maps && google.maps.places) {
                const acOptions = { componentRestrictions: { country: "in" } };
                if (pickupBiasBounds) acOptions.bounds = pickupBiasBounds;
                const auto = new google.maps.places.Autocomplete(inputEl, acOptions);
                stopAutocompleteInstances.push(auto);

                auto.addListener("place_changed", function () {
                    const place = auto.getPlace();
                    const row = $(`#${rowId}`);
                    if (place && place.geometry) {
                        row.find(".stop-lat").val(place.geometry.location.lat());
                        row.find(".stop-lng").val(place.geometry.location.lng());
                        drawRoute();
                    } else {
                        geocodeAddress(inputEl.value, function(lat, lng, resolvedAddr) {
                            row.find(".stop-lat").val(lat);
                            row.find(".stop-lng").val(lng);
                            if (resolvedAddr) row.find(".stop-input").val(resolvedAddr);
                            drawRoute();
                        });
                    }
                });

                $(inputEl).on("input", function (e) {
                    if (e && e.originalEvent && e.originalEvent.isTrusted) {
                        const row = $(`#${rowId}`);
                        row.find(".stop-lat").val("");
                        row.find(".stop-lng").val("");
                    }
                });

                $(inputEl).on("blur", function () {
                    const val = $(this).val();
                    const row = $(`#${rowId}`);
                    setTimeout(function() {
                        if (val && (!parseFloat(row.find(".stop-lat").val()) || !parseFloat(row.find(".stop-lng").val()))) {
                            geocodeAddress(val, function(lat, lng, resolvedAddr) {
                                row.find(".stop-lat").val(lat);
                                row.find(".stop-lng").val(lng);
                                if (resolvedAddr) row.find(".stop-input").val(resolvedAddr);
                                drawRoute();
                            });
                        }
                    }, 300);
                });
            }
        }

        if (typeof executeWhenGoogleMapsReady === 'function') {
            executeWhenGoogleMapsReady(initStopAutocomplete);
        } else {
            initStopAutocomplete();
        }

        // Focus newly added stop
        if (!initialAddress && inputEl) {
            inputEl.focus();
        }

        if (initialLat && initialLng) {
            drawRoute();
        } else if (!skipAutoGeocode && initialAddress && (!initialLat || !initialLng)) {
            geocodeAddress(initialAddress, function(lat, lng, resolvedAddr) {
                const row = $(`#${rowId}`);
                row.find(".stop-lat").val(lat);
                row.find(".stop-lng").val(lng);
                if (resolvedAddr) row.find(".stop-input").val(resolvedAddr);
                drawRoute();
            });
        }
    }

    $(document).on("click", "#addStopBtn", function () {
        addStopRow();
    });

    $(document).on("click", ".remove-stop-btn", function () {
        const row = $(this).closest(".stop-row");
        row.fadeOut(150, function() {
            $(this).remove();
            updateStopsUI();
            drawRoute();
        });
    });

    /* =====================================================
       UNIFIED ROUTE & RETURN DISTANCE CALCULATION
       - Forward: Pickup (A) → [Intermediate Stops] → Drop (B)
       - Return (same drop / car return): Drop (B) → Pickup (A) directly
       - Return (custom return location): Drop (B) → [Return Pickup (C)] → [Return Drop (D)] → Pickup (A)
    ===================================================== */
    let routeRequestSeq = 0;

    function formatDurationText(totalSeconds) {
        const hours = Math.floor(totalSeconds / 3600);
        const minutes = Math.floor((totalSeconds % 3600) / 60);
        let durationStr = "";
        if (hours > 0) durationStr += `${hours} hr `;
        durationStr += `${minutes} mins`;
        return durationStr;
    }

    function drawRoute() {

        const A_lat = parseFloat($("#pickup_lat").val());
        const A_lng = parseFloat($("#pickup_lng").val());
        const B_lat = parseFloat($("#drop_lat").val());
        const B_lng = parseFloat($("#drop_lng").val());

        if (!A_lat || !B_lat) return;

        const currentSeq = ++routeRequestSeq;
        const tripType = $("#trip_type").val() || "oneway";
        const isRound = (tripType === "round");
        const returnLocationType = $("input[name='return_location_type']:checked").val() || "same";

        const C_lat = parseFloat($("#return_pickup_lat").val()) || 0;
        const C_lng = parseFloat($("#return_pickup_lng").val()) || 0;
        const D_lat = parseFloat($("#return_drop_lat").val()) || 0;
        const D_lng = parseFloat($("#return_drop_lng").val()) || 0;

        // Collect all active intermediate stops
        const stops = getActiveFrontendStops();

        // Show loading state
        $("#distanceKm").html('<i class="fa-solid fa-spinner fa-spin text-xs mr-1"></i> Calculating...');
        $("#travelTime").html('<i class="fa-solid fa-spinner fa-spin text-xs mr-1"></i> Calculating...');
        $("#tripDetails").removeClass("hidden").html('<div class="text-xs text-gray-500 py-1"><i class="fas fa-spinner fa-spin mr-1"></i> Fetching optimal route...</div>');

        const unresolvedStops = stops.filter(s => !s.lat || !s.lng);
        if (unresolvedStops.length > 0) {
            Promise.all(unresolvedStops.map(s => new Promise((resolve) => {
                geocodeAddress(s.address, function (lat, lng, resolvedAddr) {
                    s.lat = lat;
                    s.lng = lng;
                    if (s.row) {
                        s.row.find(".stop-lat").val(lat);
                        s.row.find(".stop-lng").val(lng);
                        if (resolvedAddr) {
                            s.address = resolvedAddr;
                            s.row.find(".stop-input").val(resolvedAddr);
                        }
                    }
                    resolve();
                }, function () {
                    resolve();
                });
            }))).then(() => {
                if (currentSeq !== routeRequestSeq) return;
                executeRoute();
            });
            return;
        }

        executeRoute();

        function executeRoute() {
        let waypoints = [];
        let pointLabels = ["Pickup"];

        stops.forEach((s, idx) => {
            if (s.lat && s.lng) {
                waypoints.push({ location: new google.maps.LatLng(s.lat, s.lng), stopover: true });
            } else if (s.address) {
                waypoints.push({ location: s.address, stopover: true });
            }
            pointLabels.push("Stop " + (idx + 1));
        });
        pointLabels.push("Drop");

        if (isRound) {
            // Round trip: A → [stops] → B → [C] → [D] → A
            waypoints.push({ location: { lat: B_lat, lng: B_lng }, stopover: true });

            if (returnLocationType === "custom") {
                if (C_lat && C_lng && !isSameLocation(B_lat, B_lng, C_lat, C_lng)) {
                    waypoints.push({ location: { lat: C_lat, lng: C_lng }, stopover: true });
                    pointLabels.push("Return Pickup");
                }
                if (D_lat && D_lng && !isSameLocation(A_lat, A_lng, D_lat, D_lng)) {
                    waypoints.push({ location: { lat: D_lat, lng: D_lng }, stopover: true });
                    pointLabels.push("Return Drop");
                }
            }
            pointLabels.push("Pickup");

            const request = {
                origin: { lat: A_lat, lng: A_lng },
                destination: { lat: A_lat, lng: A_lng },
                waypoints: waypoints,
                optimizeWaypoints: false,
                travelMode: google.maps.TravelMode.DRIVING
            };

            directionsService.route(request, function (result, status) {
                if (currentSeq !== routeRequestSeq) return;

                if (status !== "OK") {
                    $("#distanceKm").text("Error");
                    $("#travelTime").text("Error");
                    $("#tripDetails").html('<div class="text-xs text-red-500 font-semibold py-1">Failed to calculate round trip route. Please try again.</div>');
                    return;
                }

                directionsRenderer.setDirections(result);

                const legs = result.routes[0].legs;
                const forwardLegsCount = stops.length + 1;

                let oneWayKm = 0;
                let totalKm = 0;
                let totalSeconds = 0;
                let legsHtml = "";

                legs.forEach((leg, i) => {
                    const legKm = leg.distance.value / 1000;
                    totalKm += legKm;
                    totalSeconds += leg.duration.value;

                    if (i < forwardLegsCount) {
                        oneWayKm += legKm;
                    }

                    const fromLabel = pointLabels[i] || ("Point " + i);
                    const toLabel = pointLabels[i + 1] || ("Point " + (i + 1));
                    legsHtml += `
                        <div class="flex justify-between text-xs py-0.5 text-gray-600">
                            <span>${fromLabel} → ${toLabel}</span>
                            <strong class="text-gray-800">${legKm.toFixed(2)} km</strong>
                        </div>
                    `;
                });

                const returnKm = Math.max(0, totalKm - oneWayKm);

                $("#distanceKm").text(totalKm.toFixed(2));
                $("#distance_value").val(totalKm.toFixed(2));
                $("#travelTime").text("Approx. " + formatDurationText(totalSeconds));

                $("#range_km").val(oneWayKm.toFixed(2));
                $("#billable_km").val(totalKm.toFixed(2));

                let tripDetailsHtml = `
                    <div class="font-semibold text-xs text-gray-800 mb-1.5 flex items-center justify-between">
                        <span>Trip Distance Details</span>
                        ${stops.length > 0 ? `<span class="text-[10px] bg-amber-100 text-amber-800 px-1.5 py-0.5 rounded font-bold">${stops.length} stop(s)</span>` : ''}
                    </div>
                    <div class="bg-white border rounded-lg p-2 mb-1.5 shadow-2xs space-y-0.5">${legsHtml}</div>
                    <div class="flex justify-between text-xs">
                        <span>Pickup → Drop ${stops.length > 0 ? '(via stops)' : ''}</span>
                        <strong>${oneWayKm.toFixed(2)} km</strong>
                    </div>
                    <div class="flex justify-between text-xs">
                        <span>Return Journey</span>
                        <strong>${returnKm.toFixed(2)} km</strong>
                    </div>
                    <hr class="my-1.5 border-gray-200">
                    <div class="flex justify-between font-semibold text-xs text-gray-900">
                        <span>Total Distance</span>
                        <span>${oneWayKm.toFixed(2)} + ${returnKm.toFixed(2)} = ${totalKm.toFixed(2)} km</span>
                    </div>
                `;

                $("#tripDetails").removeClass("hidden").html(tripDetailsHtml);

                if (window.CAR_DATA) {
                    renderFareBreakdown(window.CAR_DATA);
                }
            });
            return;
        }

        // One-way trip: Forward A → [stops] → B on map, plus direct car return B → A
        const forwardRequest = {
            origin: { lat: A_lat, lng: A_lng },
            destination: { lat: B_lat, lng: B_lng },
            waypoints: waypoints,
            optimizeWaypoints: false,
            travelMode: google.maps.TravelMode.DRIVING
        };

        directionsService.route(forwardRequest, function (result, status) {
            if (currentSeq !== routeRequestSeq) return;

            if (status !== "OK") {
                $("#distanceKm").text("Error");
                $("#travelTime").text("Error");
                $("#tripDetails").html('<div class="text-xs text-red-500 font-semibold py-1">Failed to calculate route. Please try again.</div>');
                return;
            }

            directionsRenderer.setDirections(result);

            let oneWayKm = 0;
            let totalSeconds = 0;
            let legsHtml = '';

            result.routes[0].legs.forEach((leg, i) => {
                const legKm = leg.distance.value / 1000;
                oneWayKm += legKm;
                totalSeconds += leg.duration.value;

                const fromLabel = pointLabels[i] || (i === 0 ? "Pickup" : ("Stop " + i));
                const toLabel = pointLabels[i + 1] || "Drop";
                legsHtml += `
                    <div class="flex justify-between text-xs py-0.5 text-gray-600">
                        <span>${fromLabel} → ${toLabel}</span>
                        <strong class="text-gray-800">${legKm.toFixed(2)} km</strong>
                    </div>
                `;
            });

            const finalizeOneWay = (returnKm) => {
                if (currentSeq !== routeRequestSeq) return;

                const totalKm = oneWayKm + returnKm;

                $("#distanceKm").text(totalKm.toFixed(2));
                $("#distance_value").val(totalKm.toFixed(2));
                $("#travelTime").text("Approx. " + formatDurationText(totalSeconds));

                $("#range_km").val(oneWayKm.toFixed(2));      // Pickup → Drop (via stops)
                $("#billable_km").val(totalKm.toFixed(2));   // Forward + direct return

                let tripDetailsHtml = `
                    <div class="font-semibold text-xs text-gray-800 mb-1.5 flex items-center justify-between">
                        <span>Trip Distance Details</span>
                        ${stops.length > 0 ? `<span class="text-[10px] bg-amber-100 text-amber-800 px-1.5 py-0.5 rounded font-bold">${stops.length} stop(s)</span>` : ''}
                    </div>
                `;
                if (stops.length > 0) {
                    tripDetailsHtml += `<div class="bg-white border rounded-lg p-2 mb-1.5 shadow-2xs space-y-0.5">${legsHtml}</div>`;
                }
                tripDetailsHtml += `
                    <div class="flex justify-between text-xs">
                        <span>Pickup → Drop ${stops.length > 0 ? '(via stops)' : ''}</span>
                        <strong>${oneWayKm.toFixed(2)} km</strong>
                    </div>
                    <div class="flex justify-between text-xs">
                        <span>Return → Pickup (Car Return)</span>
                        <strong>${returnKm.toFixed(2)} km</strong>
                    </div>
                    <hr class="my-1.5 border-gray-200">
                    <div class="flex justify-between font-semibold text-xs text-gray-900">
                        <span>Total Distance</span>
                        <span>${oneWayKm.toFixed(2)} + ${returnKm.toFixed(2)} = ${totalKm.toFixed(2)} km</span>
                    </div>
                `;

                $("#tripDetails").removeClass("hidden").html(tripDetailsHtml);

                if (window.CAR_DATA) {
                    renderFareBreakdown(window.CAR_DATA);
                }
            };

            // Direct return leg from last address (Drop B) straight to first address (Pickup A)
            directionsService.route({
                origin: { lat: B_lat, lng: B_lng },
                destination: { lat: A_lat, lng: A_lng },
                travelMode: google.maps.TravelMode.DRIVING
            }, function (retResult, retStatus) {
                if (currentSeq !== routeRequestSeq) return;
                let returnKm = oneWayKm;
                if (retStatus === "OK" && retResult.routes && retResult.routes[0] && retResult.routes[0].legs && retResult.routes[0].legs[0]) {
                    returnKm = retResult.routes[0].legs[0].distance.value / 1000;
                }
                finalizeOneWay(returnKm);
            });
        });
        }
    }

    function drawFullRoundTrip() {
        drawRoute();
    }


    /* =====================================================
       AUTOCOMPLETE INIT
    ===================================================== */
    function initAutocomplete() {
        const pickupEl = document.getElementById("pickup");
        if (!pickupEl) return;

        pickupAutocomplete = new google.maps.places.Autocomplete(
            pickupEl,
            { componentRestrictions: { country: "in" } }
        );
        pickupAutocomplete.addListener("place_changed", function () {
            const p = pickupAutocomplete.getPlace();
            if (p && p.geometry) {
                const lat = p.geometry.location.lat();
                const lng = p.geometry.location.lng();
                $("#pickup_lat").val(lat);
                $("#pickup_lng").val(lng);
                map.setCenter(p.geometry.location);
                applyFrontendPickupBias(lat, lng);
                drawRoute();
            } else {
                geocodeAddress($("#pickup").val(), function(lat, lng, resolvedAddr) {
                    $("#pickup_lat").val(lat);
                    $("#pickup_lng").val(lng);
                    if (resolvedAddr) $("#pickup").val(resolvedAddr);
                    map.setCenter({lat, lng});
                    applyFrontendPickupBias(lat, lng);
                    drawRoute();
                });
            }
        });

        dropAutocomplete = new google.maps.places.Autocomplete(
            document.getElementById("drop"),
            { componentRestrictions: { country: "in" } }
        );
        dropAutocomplete.addListener("place_changed", function () {
            const p = dropAutocomplete.getPlace();
            if (p && p.geometry) {
                $("#drop_lat").val(p.geometry.location.lat());
                $("#drop_lng").val(p.geometry.location.lng());
                drawRoute();
            } else {
                geocodeAddress($("#drop").val(), function(lat, lng, resolvedAddr) {
                    $("#drop_lat").val(lat);
                    $("#drop_lng").val(lng);
                    if (resolvedAddr) $("#drop").val(resolvedAddr);
                    drawRoute();
                });
            }
        });

        returnPickupAuto = new google.maps.places.Autocomplete(
            document.getElementById("return_pickup"),
            { componentRestrictions: { country: "in" } }
        );
        returnPickupAuto.addListener("place_changed", function () {
            const p = returnPickupAuto.getPlace();
            const handleReturnPickup = (rLat, rLng, resolvedAddr) => {
                const dLat = parseFloat($("#drop_lat").val());
                const dLng = parseFloat($("#drop_lng").val());

                if (dLat && dLng && getDistanceKm(dLat, dLng, rLat, rLng) > 5) {
                    $.toastr.error("Return pickup must be within 5 km from drop");
                    $("#return_pickup").val("");
                    $("#return_pickup_lat").val("");
                    $("#return_pickup_lng").val("");
                    drawRoute();
                    return;
                }

                $("#return_pickup_lat").val(rLat);
                $("#return_pickup_lng").val(rLng);
                if (resolvedAddr) $("#return_pickup").val(resolvedAddr);
                drawRoute();
            };

            if (p && p.geometry) {
                handleReturnPickup(p.geometry.location.lat(), p.geometry.location.lng());
            } else {
                geocodeAddress($("#return_pickup").val(), handleReturnPickup);
            }
        });

        returnDropAuto = new google.maps.places.Autocomplete(
            document.getElementById("return_drop"),
            { componentRestrictions: { country: "in" } }
        );
        returnDropAuto.addListener("place_changed", function () {
            const p = returnDropAuto.getPlace();
            const handleReturnDrop = (rLat, rLng, resolvedAddr) => {
                const A_lat = parseFloat($("#pickup_lat").val());
                const A_lng = parseFloat($("#pickup_lng").val());

                if (A_lat && A_lng && getDistanceKm(A_lat, A_lng, rLat, rLng) > 10) {
                    $.toastr.error("Return drop must be within 10 km from pickup");
                    $("#return_drop").val("");
                    $("#return_drop_lat").val("");
                    $("#return_drop_lng").val("");
                    drawRoute();
                    return;
                }

                $("#return_drop_lat").val(rLat);
                $("#return_drop_lng").val(rLng);
                if (resolvedAddr) $("#return_drop").val(resolvedAddr);
                drawRoute();
            };

            if (p && p.geometry) {
                handleReturnDrop(p.geometry.location.lat(), p.geometry.location.lng());
            } else {
                geocodeAddress($("#return_drop").val(), handleReturnDrop);
            }
        });

        // Add blur / change handlers for direct inputs geocoding
        $("#pickup").on("change blur", function() {
            const val = $(this).val();
            setTimeout(function() {
                if (val && !$("#pickup_lat").val()) {
                    geocodeAddress(val, function(lat, lng, resolvedAddr) {
                        $("#pickup_lat").val(lat);
                        $("#pickup_lng").val(lng);
                        if (resolvedAddr) $("#pickup").val(resolvedAddr);
                        if (map) map.setCenter({lat, lng});
                        applyFrontendPickupBias(lat, lng);
                        drawRoute();
                    });
                }
            }, 300);
        });

        $("#drop").on("change blur", function() {
            const val = $(this).val();
            setTimeout(function() {
                if (val && !$("#drop_lat").val()) {
                    geocodeAddress(val, function(lat, lng, resolvedAddr) {
                        $("#drop_lat").val(lat);
                        $("#drop_lng").val(lng);
                        if (resolvedAddr) $("#drop").val(resolvedAddr);
                        drawRoute();
                    });
                }
            }, 300);
        });

        $("#return_pickup").on("change blur", function() {
            const val = $(this).val();
            setTimeout(function() {
                if (val && !$("#return_pickup_lat").val()) {
                    geocodeAddress(val, function(rLat, rLng, resolvedAddr) {
                        const dLat = parseFloat($("#drop_lat").val());
                        const dLng = parseFloat($("#drop_lng").val());
                        if (dLat && dLng && getDistanceKm(dLat, dLng, rLat, rLng) > 5) {
                            $.toastr.error("Return pickup must be within 5 km from drop");
                            $("#return_pickup").val("");
                            return;
                        }
                        $("#return_pickup_lat").val(rLat);
                        $("#return_pickup_lng").val(rLng);
                        if (resolvedAddr) $("#return_pickup").val(resolvedAddr);
                        drawRoute();
                    });
                }
            }, 300);
        });

        $("#return_drop").on("change blur", function() {
            const val = $(this).val();
            setTimeout(function() {
                if (val && !$("#return_drop_lat").val()) {
                    geocodeAddress(val, function(rLat, rLng, resolvedAddr) {
                        const A_lat = parseFloat($("#pickup_lat").val());
                        const A_lng = parseFloat($("#pickup_lng").val());
                        if (A_lat && A_lng && getDistanceKm(A_lat, A_lng, rLat, rLng) > 10) {
                            $.toastr.error("Return drop must be within 10 km from pickup");
                            $("#return_drop").val("");
                            return;
                        }
                        $("#return_drop_lat").val(rLat);
                        $("#return_drop_lng").val(rLng);
                        if (resolvedAddr) $("#return_drop").val(resolvedAddr);
                        drawRoute();
                    });
                }
            }, 300);
        });

        // Clear stale coordinates when user edits inputs
        $("#pickup").on("input", function(e) {
            if ((e && e.originalEvent && e.originalEvent.isTrusted) || !$(this).val()) {
                $("#pickup_lat").val("");
                $("#pickup_lng").val("");
            }
        });
        $("#drop").on("input", function(e) {
            if ((e && e.originalEvent && e.originalEvent.isTrusted) || !$(this).val()) {
                $("#drop_lat").val("");
                $("#drop_lng").val("");
            }
        });
        $("#return_pickup").on("input", function(e) {
            if (e && e.originalEvent && e.originalEvent.isTrusted) {
                $("#return_pickup_lat").val("");
                $("#return_pickup_lng").val("");
            }
            if (!$(this).val()) {
                $("#return_pickup_lat").val("");
                $("#return_pickup_lng").val("");
                drawRoute();
            }
        });
        $("#return_drop").on("input", function(e) {
            if (e && e.originalEvent && e.originalEvent.isTrusted) {
                $("#return_drop_lat").val("");
                $("#return_drop_lng").val("");
            }
            if (!$(this).val()) {
                $("#return_drop_lat").val("");
                $("#return_drop_lng").val("");
                drawRoute();
            }
        });
    }

    /* =====================================================
       INIT
    ===================================================== */
    // Initialize Google Maps and Autocomplete when the API is ready
if (typeof executeWhenGoogleMapsReady === 'function') {
    executeWhenGoogleMapsReady(() => {
        initRouteMap();
        initAutocomplete();
    });
} else {
    // Fallback: poll for google.maps availability
    const interval = setInterval(() => {
        if (typeof google !== 'undefined' && google.maps && google.maps.places) {
            clearInterval(interval);
            initRouteMap();
            initAutocomplete();
        }
    }, 200);
}

    /* =====================================================
       CURRENT LOCATION (PICKUP ONLY)
    ===================================================== */
    $("#useCurrentLocation").on("click", function () {
        if (!navigator.geolocation) {
            $.toastr.error("Geolocation not supported");
            return;
        }

        navigator.geolocation.getCurrentPosition(function (position) {
            const lat = position.coords.latitude;
            const lng = position.coords.longitude;

            $("#pickup_lat").val(lat);
            $("#pickup_lng").val(lng);
            applyFrontendPickupBias(lat, lng);

            const geocoder = new google.maps.Geocoder();
            geocoder.geocode({ location: { lat, lng } }, function (results, status) {
                if (status === "OK" && results[0]) {
                    $("#pickup").val(results[0].formatted_address);
                    map.setCenter({ lat, lng });
                    drawRoute();
                }
            });
        });
    });

    /* =====================================================   
    // FARE BREAKDOWN RENDER
    ===================================================== */
    function renderFareBreakdown(carData) {
        if (!carData) return;

        const tripType = $("#trip_type").val();
        const apiTripType = tripType === "oneway" ? "one_way" : "round_trip";
        const billableKm = parseFloat($("#billable_km").val() || 0);

        if (billableKm <= 0) {
            $("#fareBreakdown").html("");
            $("#totalFareBottom").text("0");
            $("#totalFareSticky").text("0");
            $("#totalFare").text("0");
            return;
        }

        // Show a loading state
        $("#fareBreakdown").html('<div class="text-gray-500 text-center py-2"><i class="fas fa-spinner fa-spin mr-2"></i> Calculating fare...</div>');

        let days = 1;
        let hours = 0;
        
        const pDateVal = $("#pickupDate").val();
        const pTimeVal = $("#pickupTime").val();
        const rDateVal = $("#returnDate").val();
        const rTimeVal = $("#returnTime").val();

        if (apiTripType === "round_trip") {
            const pPicker = document.querySelector("#pickupDate")._flatpickr;
            const rPicker = document.querySelector("#returnDate")._flatpickr;
            
            const pDate = pPicker ? pPicker.selectedDates[0] : null;
            const rDate = rPicker ? rPicker.selectedDates[0] : null;

            if (pDate && rDate) {
                if (rDate > pDate) {
                    const diffTime = Math.abs(rDate - pDate);
                    days = Math.ceil(diffTime / (1000 * 60 * 60 * 24)) + 1;
                } else if (rDate.toDateString() === pDate.toDateString()) {
                    days = 1;
                }
            } else {
                days = 1; 
            }

            // Calculate exact hours for "Per Hour" charges
            if (pDateVal && pTimeVal && rDateVal && rTimeVal) {
                // Helper to convert "12:00 PM to 02:00 PM" or "12:00 PM" into 24h format "12:00"
                const to24h = (timeStr) => {
                    const firstPart = timeStr.split(' to ')[0].trim();
                    const parts = firstPart.split(' ');
                    const timePart = parts[0];
                    const ampm = parts[1] ? parts[1].toUpperCase() : '';
                    let [h, m] = timePart.split(':').map(Number);
                    if (ampm === "PM" && h < 12) h += 12;
                    if (ampm === "AM" && h === 12) h = 0;
                    return `${h.toString().padStart(2, '0')}:${m.toString().padStart(2, '0')}`;
                };

                const pTimeClean = to24h(pTimeVal);
                const rTimeClean = to24h(rTimeVal);

                const start = new Date(`${pDateVal}T${pTimeClean}`);
                const end = new Date(`${rDateVal}T${rTimeClean}`);
                if (end > start) {
                    hours = (end - start) / (1000 * 60 * 60);
                }
            }
        } else {
            // One-way might still have waiting hours or specific hourly components
            hours = 0; 
        }

        const isAcChecked = $("#acToggle").length > 0 ? ($("#acToggle").is(":checked") ? 1 : 0) : (carData.is_ac ? 1 : 0);

        const payload = {
            car_id: carData.id,
            distance_km: billableKm,
            trip_type: apiTripType,
            days: days,
            hours: hours.toFixed(2), // Send precise hours
            waiting_minutes: 0,
            is_ac: isAcChecked
        };

        $.ajax({
            url: "/calculate-charges",
            type: "POST",
            contentType: "application/json",
            data: JSON.stringify(payload),
            success: function (res) {
                if (res && res.success && res.data) {
                    const data = res.data;
                    let html = "";

                    if (data.charges_breakdown && data.charges_breakdown.length > 0) {
                        data.charges_breakdown.forEach(charge => {
                            const mainLabel = charge.charge_title;
                            const isIncluded = Math.round(charge.amount) === 0;

                            // Build sub-detail text (shown smaller below label)
                            let detailText = '';
                            if (charge.unit !== 'Flat' && !isIncluded) {
                                detailText = `${charge.quantity} ${charge.unit} × ${data.currency || '₹'}${charge.rate}`;
                            }

                            let minBadge = '';
                            if (charge.is_minimum_applied) {
                                minBadge = `<span class="text-[10px] text-red-500 bg-red-50 px-1 rounded ml-1">Min. Applied</span>`;
                            }

                            html += `
              <div class="flex justify-between items-start text-gray-700 py-0.5 gap-2">
                <div class="flex-1 min-w-0">
                  <div class="text-sm font-medium leading-tight">${mainLabel}${minBadge}</div>
                  ${detailText ? `<div class="text-xs text-gray-400 leading-tight truncate">${detailText}</div>` : ''}
                </div>
                <span class="font-medium text-sm whitespace-nowrap flex-shrink-0">${isIncluded ? 'Included' : (data.currency || '₹') + ' ' + Math.round(charge.amount)}</span>
              </div>`;
                        });
                    } else {
                        html = '<div class="text-gray-500">No charges applied.</div>';
                    }

                    $("#fareBreakdown").html(html);

                    const total = Math.round(data.total_amount || 0);
                    $("#totalFareBottom").text(total);
                    $("#totalFareSticky").text(total);
                    $("#totalFare").text(total);
                } else {
                    $("#fareBreakdown").html('<div class="text-red-500 text-sm">Failed to calculate fare properly.</div>');
                }
            },
            error: function (xhr) {
                console.error("Fare calculation error:", xhr.responseText);
                const err = xhr.responseJSON || {};
                const msg = err.error || err.debug || err.message || "Error calculating fare. Please check connection.";
                $("#fareBreakdown").html(`<div class="text-red-500 text-sm">${msg}</div>`);
                showToast("Calculation Error", msg, "error");
            }
        });
    }


    // =====================================================
    // TIME SLOTS DYNAMIC FILTERING
    // =====================================================
    function updateAvailableTimeSlots() {
        const pDateVal = $("#pickupDate").val();
        if (!pDateVal) return;

        const now = new Date();
        const selectedDate = new Date(pDateVal);
        const isToday = now.toDateString() === selectedDate.toDateString();

        let enabledCount = 0;

        $("#pickupTime option").each(function() {
            const slotVal = $(this).val(); 
            const parts = slotVal.split(' '); 
            const timePart = parts[0]; 
            const ampm = parts[1]; 
            
            let [hours, minutes] = timePart.split(':').map(Number);
            if (ampm === "PM" && hours < 12) hours += 12;
            if (ampm === "AM" && hours === 12) hours = 0;

            const slotStartTime = new Date(selectedDate);
            slotStartTime.setHours(hours, minutes, 0, 0);

            if (isToday) {
                // Minimum 30 minutes from now
                const minTime = new Date(now.getTime() + (30 * 60 * 1000));
                
                if (slotStartTime < minTime) {
                    $(this).prop('disabled', true).addClass('text-gray-400');
                } else {
                    $(this).prop('disabled', false).removeClass('text-gray-400');
                    enabledCount++;
                }
            } else {
                $(this).prop('disabled', false).removeClass('text-gray-400');
                enabledCount++;
            }
            $(this).show(); 
        });

        // If today is exhausted, auto-switch to tomorrow
        if (isToday && enabledCount === 0) {
            const tomorrow = new Date(now);
            tomorrow.setDate(tomorrow.getDate() + 1);
            const fp = document.querySelector("#pickupDate")._flatpickr;
            if (fp) {
                fp.setDate(tomorrow);
                return; // fp.setDate will trigger change event
            }
        }

        // If current selected option is now disabled, select the first enabled one
        if ($("#pickupTime option:selected").is(":disabled") || $("#pickupTime option:selected").is(":hidden")) {
            $("#pickupTime option:not(:disabled):first").prop('selected', true);
        }
        
        if (window.CAR_DATA) {
            renderFareBreakdown(window.CAR_DATA);
        }
    }

    // =====================================================
    // ROUND TRIP DATE/TIME VALIDATION
    // =====================================================
    function validateRoundTripSchedule() {
        const tripType = $("#trip_type").val();
        if (tripType !== "round") return true;

        const pickupDate = $("#pickupDate").val();
        const pickupTime = $("#pickupTime").val();
        const returnDate = $("#returnDate").val();
        const returnTime = $("#returnTime").val();

        if (!pickupDate || !pickupTime || !returnDate || !returnTime) return true;

        if (pickupDate === returnDate) {
            if (pickupTime === returnTime) {
                showToast("Warning", "We can't do this. Return date and time cannot be the same as pickup date and time.", "warning");
                return false;
            }

            // Extract minutes for comparison
            const getMinutes = (timeStr) => {
                const parts = timeStr.split(' ');
                const timePart = parts[0];
                const ampm = parts[1];
                let [hours, minutes] = timePart.split(':').map(Number);
                if (ampm === "PM" && hours < 12) hours += 12;
                if (ampm === "AM" && hours === 12) hours = 0;
                return hours * 60 + minutes;
            };

            const pickupMins = getMinutes(pickupTime);
            const returnMins = getMinutes(returnTime);

            if (returnMins < pickupMins) {
                showToast("Warning", "We can't do this. Return time cannot be earlier than pickup time.", "warning");
                return false;
            }
        }
        return true;
    }

    // =====================================================
    // DATE PICKER INIT
    // =====================================================
    // Initialize Date Pickers (Merged & Cleaned)
    const returnDatePicker = flatpickr("#returnDate", {
        altInput: true,
        altFormat: "d M, Y",
        dateFormat: "Y-m-d",
        minDate: "today",
        disableMobile: true,
        onChange: function() { 
            if (window.CAR_DATA) renderFareBreakdown(window.CAR_DATA); 
            validateRoundTripSchedule();
        }
    });

    flatpickr("#pickupDate", {
        altInput: true,
        altFormat: "d M, Y",
        dateFormat: "Y-m-d",
        defaultDate: "today",
        minDate: "today",
        disableMobile: true,
        onChange: function(selectedDates) { 
            if (selectedDates.length) {
                returnDatePicker.set("minDate", selectedDates[0]);
            }
            updateAvailableTimeSlots();
            validateRoundTripSchedule();
        }
    });

    // Call once on init to filter today's slots
    setTimeout(updateAvailableTimeSlots, 1000);
    // Time Slots Listeners
    $("#pickupTime, #returnTime").on("change", function() {
        if (window.CAR_DATA) renderFareBreakdown(window.CAR_DATA);
        validateRoundTripSchedule();
    });

    // AC Toggle
    $(document).on("change", "#acToggle", function() {
        if (window.CAR_DATA) {
            renderFareBreakdown(window.CAR_DATA);
        }
    });

    // =====================================================
    // TOGGLE
    // =====================================================

    // var options = {
    //   strings: ["FORCE", "TAXI", "CAR", "CABS", "BUS", "TEMPO"],
    //   typeSpeed: 100,
    //   backSpeed: 50,
    //   backDelay: 2000,
    //   startDelay: 500,
    //   loop: true
    // };
    // var typed = new Typed("#typed", options);

    $('.faq-toggle').on('click', function () {
        const $button = $(this);
        const $content = $button.next('.faq-content');
        const $icon = $button.find('svg');
        $('.faq-content').not($content).slideUp();
        $('.faq-toggle svg').not($icon).removeClass('rotate-180');
        $content.slideToggle();
        $icon.toggleClass('rotate-180');
    });
    /**
     * =============================================================================
     * TOAST NOTIFICATION PLUGIN
     * A customizable toast notification system with animations and themes
     * =============================================================================
     */
    document.documentElement.classList.remove('dark');
    document.documentElement.style.colorScheme = 'light';
    function enforceLightMode() {
        if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
            // Force light mode
            document.documentElement.style.backgroundColor = "#ffffff"; // White background
            document.documentElement.style.color = "#000000"; // Black text
            document.documentElement.setAttribute("data-theme", "light"); // Optional for CSS usage
        }
    }

    // Run on page load
    enforceLightMode();

    // Listen for changes (if user switches theme)
    window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', enforceLightMode);

    $.toastr = (function () {
        // -------------------------------------------------------------------------
        // DEFAULT CONFIGURATION
        // -------------------------------------------------------------------------
        const defaults = {
            position: 'top-right',
            duration: 5000,
            closeButton: true,
            progressBar: true,
            escapeHtml: true,
            showDuration: 500,    // Duration for show animation in ms
            hideDuration: 500,    // Duration for hide animation in ms
            animation: 'fade', // Animation type: 'fade', 'slide', 'bounce'
            easing: 'ease'  // CSS easing function for animations
        };

        // Container registry for different positions
        const containers = {};

        // -------------------------------------------------------------------------
        // CONTAINER MANAGEMENT
        // -------------------------------------------------------------------------

        /**
         * Creates a container for toasts at a specific position
         * @param {string} position Position identifier (e.g., 'top-right')
         * @return {jQuery} Container element
         */
        function createContainer(position) {
            const container = $('<div>').addClass(getPositionClass(position));
            $('body').append(container);
            return container;
        }

        /**
         * Get position-specific CSS classes
         * @param {string} position Position identifier
         * @return {string} CSS classes for the specified position
         */
        function getPositionClass(position) {
            const positionClasses = {
                'top-right': 'fixed top-4 right-4 z-50 flex flex-col gap-4 max-w-xs sm:max-w-sm',
                'top-left': 'fixed top-4 left-4 z-50 flex flex-col gap-4 max-w-xs sm:max-w-sm',
                'bottom-right': 'fixed bottom-4 right-4 z-50 flex flex-col gap-4 max-w-xs sm:max-w-sm',
                'bottom-left': 'fixed bottom-4 left-4 z-50 flex flex-col gap-4 max-w-xs sm:max-w-sm',
                'top-center': 'fixed top-4 left-1/2 transform -translate-x-1/2 z-50 flex flex-col gap-4 max-w-xs sm:max-w-sm',
                'bottom-center': 'fixed bottom-4 left-1/2 transform -translate-x-1/2 z-50 flex flex-col gap-4 max-w-xs sm:max-w-sm'
            };
            return positionClasses[position] || positionClasses['top-right'];
        }

        // -------------------------------------------------------------------------
        // TOAST APPEARANCE HELPERS
        // -------------------------------------------------------------------------

        /**
         * Get CSS classes for different toast types
         * @param {string} type Toast type ('success', 'error', 'warning', 'info')
         * @return {string} CSS classes for the specified type
         */
        function getTypeClass(type) {
            const typeClasses = {
                'success': 'bg-green-100 border-l-4 border-green-500 text-green-800',
                'error': 'bg-red-100 border-l-4 border-red-500 text-red-800',
                'warning': 'bg-yellow-100 border-l-4 border-yellow-500 text-yellow-800',
                'info': 'bg-blue-100 border-l-4 border-blue-500 text-blue-800'
            };
            return typeClasses[type] || typeClasses['info'];
        }

        /**
         * Get SVG icon for toast type
         * @param {string} type Toast type
         * @return {string} SVG markup for the icon
         */
        function getIconSVG(type) {
            const icons = {
                'success': `<svg class="w-5 h-5 text-green-500" fill="currentColor" viewBox="0 0 20 20" xmlns="http://www.w3.org/2000/svg"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"></path></svg>`,
                'error': `<svg class="w-5 h-5 text-red-500" fill="currentColor" viewBox="0 0 20 20" xmlns="http://www.w3.org/2000/svg"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"></path></svg>`,
                'warning': `<svg class="w-5 h-5 text-yellow-500" fill="currentColor" viewBox="0 0 20 20" xmlns="http://www.w3.org/2000/svg"><path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clip-rule="evenodd"></path></svg>`,
                'info': `<svg class="w-5 h-5 text-blue-500" fill="currentColor" viewBox="0 0 20 20" xmlns="http://www.w3.org/2000/svg"><path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd"></path></svg>`
            };
            return icons[type] || icons['info'];
        }

        // -------------------------------------------------------------------------
        // ANIMATION FUNCTIONS
        // -------------------------------------------------------------------------

        /**
         * Apply show animation to toast element
         * @param {jQuery} toast Toast element
         * @param {Object} options Animation options
         */
        function applyShowAnimation(toast, options) {
            const position = options.position;
            const isTop = position.includes('top');
            const transition = `all ${options.showDuration}ms ${options.easing}`;
            switch (options.animation) {
                case 'slide':
                    // Determine slide-in direction based on position
                    if (isTop) {
                        toast.css({
                            'transform': 'translateY(-100%)',
                            'opacity': '0',
                            'transition': transition
                        });
                        setTimeout(() => {
                            toast.css({
                                'transform': 'translateY(0)',
                                'opacity': '1'
                            });
                        }, 10);
                    } else {
                        toast.css({
                            'transform': 'translateY(100%)',
                            'opacity': '0',
                            'transition': transition
                        });
                        setTimeout(() => {
                            toast.css({
                                'transform': 'translateY(0)',
                                'opacity': '1'
                            });
                        }, 10);
                    }
                    break;
                case 'bounce':
                    // Determine bounce-in direction based on position
                    if (isTop) {
                        toast.css({
                            'transform': 'translateY(-120%)',
                            'opacity': '0',
                            'transition': transition
                        });
                        setTimeout(() => {
                            toast.css({
                                'transform': 'translateY(0)',
                                'opacity': '1'
                            });
                            // Add slight bounce effect
                            setTimeout(() => {
                                toast.css({
                                    'transform': 'translateY(-10%)',
                                    'transition': `all 200ms ${options.easing}`
                                });
                                setTimeout(() => {
                                    toast.css({
                                        'transform': 'translateY(0)',
                                        'transition': `all 200ms ${options.easing}`
                                    });
                                }, 200);
                            }, options.showDuration);
                        }, 10);
                    } else {
                        toast.css({
                            'transform': 'translateY(120%)',
                            'opacity': '0',
                            'transition': transition
                        });
                        setTimeout(() => {
                            toast.css({
                                'transform': 'translateY(0)',
                                'opacity': '1'
                            });
                            // Add slight bounce effect
                            setTimeout(() => {
                                toast.css({
                                    'transform': 'translateY(10%)',
                                    'transition': `all 200ms ${options.easing}`
                                });
                                setTimeout(() => {
                                    toast.css({
                                        'transform': 'translateY(0)',
                                        'transition': `all 200ms ${options.easing}`
                                    });
                                }, 200);
                            }, options.showDuration);
                        }, 10);
                    }
                    break;
                case 'fade':
                default:
                    // Simple fade-in
                    toast.css({
                        'opacity': '0',
                        'transition': transition
                    });
                    setTimeout(() => {
                        toast.css('opacity', '1');
                    }, 10);
                    break;
            }
        }

        /**
         * Apply hide animation to toast element
         * @param {jQuery} toast Toast element
         * @param {Object} options Animation options
         */
        function applyHideAnimation(toast, options) {
            const position = options.position;
            const isTop = position.includes('top');
            const transition = `all ${options.hideDuration}ms ${options.easing}`;
            switch (options.animation) {
                case 'slide':
                    if (isTop) {
                        toast.css({
                            'transform': 'translateY(-100%)',
                            'opacity': '0',
                            'transition': transition
                        });
                    } else {
                        toast.css({
                            'transform': 'translateY(100%)',
                            'opacity': '0',
                            'transition': transition
                        });
                    }
                    break;
                case 'bounce':
                    toast.css({
                        'transform': 'scale(0.8)',
                        'opacity': '0',
                        'transition': transition
                    });
                    break;
                case 'fade':
                default:
                    toast.css({
                        'opacity': '0',
                        'transition': transition
                    });
                    break;
            }
        }

        // -------------------------------------------------------------------------
        // TOAST CREATION AND MANAGEMENT
        // -------------------------------------------------------------------------

        /**
         * Create a toast element
         * @param {string} type Toast type
         * @param {string} message Toast message
         * @param {string} title Optional toast title
         * @param {Object} options Toast configuration options
         * @return {jQuery} Created toast element
         */
        function createToast(type, message, title, options) {
            // Create base toast element
            const toastElement = $('<div>').addClass(`w-full rounded-lg shadow-lg overflow-hidden ${getTypeClass(type)}`);
            // Add pulse animation to icon for added emphasis
            const iconAnimation = `
                @keyframes pulse-${type} {
                    0% { transform: scale(1); }
                    50% { transform: scale(1.1); }
                    100% { transform: scale(1); }
                }
            `;

            // Toast inner content with improved layout
            let contentHtml = `
                <style>${iconAnimation}</style>
                <div class="p-4">
                    <div class="flex items-start">
                        <div class="flex-shrink-0 mt-0.5">
                            <div style="animation: pulse-${type} 2s infinite">${getIconSVG(type)}</div>
                        </div>
                        <div class="ml-3 flex-1 mr-2">
            `;
            // Add title if provided with better styling
            if (title) {
                contentHtml += `<p class="text-sm font-semibold break-words">
                    ${options.escapeHtml ? $('<div>').text(title).html() : title}
                </p>`;
            }
            // Add message with better spacing and text wrapping
            contentHtml += `
                <p class="${title ? 'mt-1' : ''} text-sm break-words">
                    ${options.escapeHtml ? $('<div>').text(message).html() : message}
                </p>
            `;
            contentHtml += `</div>`;
            // Add close button if enabled with better positioning
            if (options.closeButton) {
                contentHtml += `
                    <div class="flex-shrink-0 flex">
                        <button class="close-toast inline-flex text-gray-400 hover:text-gray-500 focus:outline-none transition-all duration-300 transform hover:rotate-90">
                            <svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor">
                                <path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd" />
                            </svg>
                        </button>
                    </div>
                `;
            }
            contentHtml += `</div></div>`;
            // Add animated progress bar if enabled
            if (options.progressBar) {
                contentHtml += `
                    <div class="w-full bg-gray-100 h-1 progress-bar-container">
                        <div class="h-1 progress-bar bg-${type === 'info' ? 'blue' : type === 'success' ? 'green' : type === 'warning' ? 'yellow' : 'red'}-500" style="width: 100%; transition: width linear;"></div>
                    </div>
                `;
            }
            toastElement.html(contentHtml);
            return toastElement;
        }

        /**
         * Add toast to container with animations
         * @param {jQuery} toast Toast element
         * @param {string} position Position identifier
         * @param {Object} options Toast configuration options
         */
        function addToast(toast, position, options) {
            // Get or create container for the position
            if (!containers[position]) {
                containers[position] = createContainer(position);
            }
            const container = containers[position];
            // Add toast to container based on position
            const isTopPosition = position.includes('top');
            if (isTopPosition) {
                container.prepend(toast);
            } else {
                container.append(toast);
            }
            // Apply show animation
            applyShowAnimation(toast, options);
        }

        /**
         * Remove toast with animations
         * @param {jQuery} toast Toast element
         * @param {Object} options Toast configuration options
         */
        function removeToast(toast, options = {}) {
            // Default to standard hide duration if not specified
            const hideDuration = options.hideDuration || defaults.hideDuration;
            // Skip if toast is already being removed
            if (toast.data('removing')) return;
            // Mark as removing to prevent duplicate removal
            toast.data('removing', true);
            // Stop any progress update
            const progressInterval = toast.data('progressInterval');
            if (progressInterval) {
                clearInterval(progressInterval);
            }
            // Apply hide animation
            applyHideAnimation(toast, options);
            // Remove element after animation completes
            setTimeout(() => {
                toast.remove();
                // Clean up empty containers
                $.each(containers, (position, container) => {
                    if (container.children().length === 0) {
                        container.remove();
                        delete containers[position];
                    }
                });
            }, hideDuration);
        }

        /**
         * Update progress bar width with animation
         * @param {jQuery} toast Toast element
         * @param {number} progress Progress percentage (0-100)
         */
        function updateProgressBar(toast, progress) {
            const progressBar = toast.find('.progress-bar');
            if (progressBar.length) {
                progressBar.css({
                    'width': progress + '%',
                    'transition': 'width 100ms linear'
                });
            }
        }

        /**
         * Pause toast dismissal
         * @param {jQuery} toast Toast element
         */
        function pauseToast(toast) {
            // If toast is being removed or already paused, do nothing
            if (toast.data('removing') || toast.data('paused')) return;
            // Mark toast as paused
            toast.data('paused', true);
            // Clear the auto dismiss timeout
            const timeout = toast.data('autoDismissTimeout');
            if (timeout) {
                clearTimeout(timeout);
                // Store the remaining time
                const elapsed = Date.now() - toast.data('startTime');
                const remaining = toast.data('duration') - elapsed;
                toast.data('remainingTime', remaining > 0 ? remaining : 0);
            }
            // Pause progress interval
            const progressInterval = toast.data('progressInterval');
            if (progressInterval) {
                clearInterval(progressInterval);
                // Store current progress
                toast.data('currentProgress', toast.find('.progress-bar').width() / toast.find('.progress-bar-container').width() * 100);
            }
            // Add a subtle scale effect to indicate toast is paused
            toast.css({
                'transform': 'scale(1.02)',
                'transition': 'transform 300ms ease',
                'box-shadow': '0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05)'
            });
        }

        /**
         * Resume toast dismissal
         * @param {jQuery} toast Toast element
         * @param {Object} options Toast configuration options
         */
        function resumeToast(toast, options) {
            // If toast is being removed or not paused, do nothing
            if (toast.data('removing') || !toast.data('paused')) return;

            // Reset the subtle scale effect
            toast.css({
                'transform': 'scale(1)',
                'transition': 'transform 300ms ease',
                'box-shadow': ''
            });

            // Get remaining time or use default duration
            const remaining = toast.data('remainingTime') || options.duration;

            // Resume auto dismiss if there's remaining time
            if (remaining > 0) {
                toast.data('autoDismissTimeout', setTimeout(() => {
                    if (toast.parent().length && !toast.data('removing') && !toast.data('paused')) {
                        removeToast(toast, options);
                    }
                }, remaining));

                // Update start time
                toast.data('startTime', Date.now());
                toast.data('duration', remaining);
            }

            // Resume progress bar if enabled
            if (options.progressBar) {
                const currentProgress = toast.data('currentProgress') || 100;
                const progressSteps = remaining / 100; // Update every ~100ms
                let progressValue = currentProgress;

                const progressInterval = setInterval(() => {
                    progressValue = Math.max(0, progressValue - (100 / (remaining / 100)));

                    if (toast.parent().length && !toast.data('removing')) {
                        updateProgressBar(toast, progressValue);
                    }

                    if (progressValue <= 0) {
                        clearInterval(progressInterval);
                    }
                }, 100);

                toast.data('progressInterval', progressInterval);
            }

            // Mark toast as not paused
            toast.data('paused', false);
        }

        /**
         * Add clickable ripple effect to toast
         * @param {jQuery} toast Toast element
         */
        function addRippleEffect(toast) {
            toast.on('mousedown', function (e) {
                if ($(e.target).hasClass('close-toast') || $(e.target).parents('.close-toast').length) {
                    return; // Skip ripple on close button
                }

                const ripple = $('<span>');
                const size = Math.max(toast.width(), toast.height());

                ripple.css({
                    position: 'absolute',
                    top: e.pageY - toast.offset().top - size / 2,
                    left: e.pageX - toast.offset().left - size / 2,
                    width: size + 'px',
                    height: size + 'px',
                    borderRadius: '50%',
                    backgroundColor: 'rgba(255, 255, 255, 0.3)',
                    transform: 'scale(0)',
                    transition: 'transform 600ms linear, opacity 600ms linear',
                    opacity: 1,
                    pointerEvents: 'none'
                });

                toast.append(ripple);

                setTimeout(() => {
                    ripple.css({
                        'transform': 'scale(2)',
                        'opacity': '0'
                    });

                    setTimeout(() => {
                        ripple.remove();
                    }, 600);
                }, 10);
            });

            // Ensure proper relative positioning for the ripple
            toast.css('position', 'relative');
            toast.css('overflow', 'hidden');
        }

        /**
         * Main toast creation function
         * @param {string} type Toast type
         * @param {string} message Toast message
         * @param {string} title Optional toast title
         * @param {Object} userOptions User configuration options
         * @return {jQuery} Created toast element
         */
        function show(type, message, title, userOptions = {}) {
            // Merge user options with defaults
            const options = $.extend({}, defaults, userOptions);

            // Create toast element
            const toast = createToast(type, message, title, options);

            // Add click event to close button
            toast.find('.close-toast').on('click', function () {
                removeToast(toast, options);
            });

            // Add hover events to pause/resume toast
            toast.on('mouseenter', function () {
                pauseToast(toast);
            }).on('mouseleave', function () {
                resumeToast(toast, options);
            });

            // Add ripple effect on click
            addRippleEffect(toast);

            // Add toast to container with animations
            addToast(toast, options.position, options);

            // Store the start time
            toast.data('startTime', Date.now());
            toast.data('duration', options.duration);

            // Handle progress bar and auto dismiss
            if (options.duration > 0) {
                // For progressBar, update at intervals
                if (options.progressBar) {
                    const intervalDuration = 100; // Update progress every 100ms
                    const steps = options.duration / intervalDuration;
                    let currentStep = 0;

                    const progressInterval = setInterval(() => {
                        // Skip updates if toast is paused
                        if (toast.data('paused')) return;

                        currentStep++;
                        const progress = 100 - ((currentStep / steps) * 100);

                        if (toast.parent().length && !toast.data('removing')) {
                            updateProgressBar(toast, progress);
                        }

                        if (currentStep >= steps) {
                            clearInterval(progressInterval);
                        }
                    }, intervalDuration);

                    toast.data('progressInterval', progressInterval);
                }

                // Auto dismiss after duration
                toast.data('autoDismissTimeout', setTimeout(() => {
                    if (toast.parent().length && !toast.data('removing') && !toast.data('paused')) {
                        removeToast(toast, options);
                    }
                }, options.duration));
            }

            // Return toast element for chaining
            return toast;
        }

        // -------------------------------------------------------------------------
        // PUBLIC API
        // -------------------------------------------------------------------------
        return {
            /**
             * Show success toast notification
             * @param {string} message Toast message
             * @param {string} title Optional toast title
             * @param {Object} options Toast configuration options
             * @return {jQuery} Created toast element
             */
            success: (message, title, options) => show('success', message, title, options),

            /**
             * Show error toast notification
             * @param {string} message Toast message
             * @param {string} title Optional toast title
             * @param {Object} options Toast configuration options
             * @return {jQuery} Created toast element
             */
            error: (message, title, options) => show('error', message, title, options),

            /**
             * Show warning toast notification
             * @param {string} message Toast message
             * @param {string} title Optional toast title
             * @param {Object} options Toast configuration options
             * @return {jQuery} Created toast element
             */
            warning: (message, title, options) => show('warning', message, title, options),

            /**
             * Show info toast notification
             * @param {string} message Toast message
             * @param {string} title Optional toast title
             * @param {Object} options Toast configuration options
             * @return {jQuery} Created toast element
             */
            info: (message, title, options) => show('info', message, title, options),

            /**
             * Set default options for all toasts
             * @param {Object} options Default configuration options
             */
            setDefaults: (options) => {
                $.extend(defaults, options);
            },

            /**
             * Clear all active toasts
             */
            clear: () => {
                $.each(containers, (position, container) => {
                    container.find('div').each(function () {
                        const toast = $(this);

                        // Clear any pending auto-dismiss timeout
                        const timeout = toast.data('autoDismissTimeout');
                        if (timeout) {
                            clearTimeout(timeout);
                        }

                        // Clear any progress interval
                        const interval = toast.data('progressInterval');
                        if (interval) {
                            clearInterval(interval);
                        }

                        removeToast(toast, defaults);
                    });
                });
            }
        };
    })();

    // Add as jQuery plugin
    $.fn.toastr = function (options) {
        return this;
    };

    // ==========================================
    // UTILITY FUNCTIONS
    // ==========================================

    /**
     * Helper function to update or add query string parameter
     */
    function updateQueryStringParameter(uri, key, value) {
        var re = new RegExp("([?&])" + key + "=.*?(&|$)", "i");
        var separator = uri.indexOf('?') !== -1 ? "&" : "?";
        if (uri.match(re)) {
            return uri.replace(re, '$1' + key + "=" + value + '$2');
        } else {
            return uri + separator + key + "=" + value;
        }
    }


    // User dropdown toggle
    $("#user-menu-button").click(function () {
        if ($("#user-dropdown").hasClass("hidden")) {
            $("#user-dropdown").removeClass("hidden");
            setTimeout(function () {
                $("#user-dropdown").removeClass("opacity-0 scale-95").addClass("opacity-100 scale-100");
            }, 10);
        } else {
            $("#user-dropdown").removeClass("opacity-100 scale-100").addClass("opacity-0 scale-95");
            setTimeout(function () {
                $("#user-dropdown").addClass("hidden");
            }, 200);
        }
    });

    // Close user dropdown when clicking outside
    $(document).click(function (e) {
        if (!$(e.target).closest('#user-menu-button, #user-dropdown').length && !$("#user-dropdown").hasClass("hidden")) {
            $("#user-dropdown").removeClass("opacity-100 scale-100").addClass("opacity-0 scale-95");
            setTimeout(function () {
                $("#user-dropdown").addClass("hidden");
            }, 200);
        }
    });


    $('#notification-button').click(function () {
        if ($('#notification-dropdown').hasClass('hidden')) {
            $('#notification-dropdown').removeClass('hidden');
            setTimeout(function () {
                $('#notification-dropdown').removeClass('opacity-0 scale-95').addClass('opacity-100 scale-100');
            }, 10);
        } else {
            $('#notification-dropdown').removeClass('opacity-100 scale-100').addClass('opacity-0 scale-95');
            setTimeout(function () {
                $('#notification-dropdown').addClass('hidden');
            }, 200);
        }
    });

    // Close Notification Dropdown 
    $(document).click(function (e) {
        if (!$(e.target).closest('#notification-button, #notification-dropdown').length && !$('#notification-dropdown').hasClass('hidden')) {
            $('#notification-dropdown').removeClass('opacity-100 scale-100').addClass('opacity-0 scale-95');
            setTimeout(function () {
                $('#notification-dropdown').addClass('hidden');
            }, 200);
        }
    });

    // =====================================================
    // PLACE BOOKING (SUBMIT FORM)
    // =====================================================
    $("#bookingForm").on("submit", function (e) {
        e.preventDefault();

        // 🔐 Check Login Status First
        const token = localStorage.getItem("customer_token");
        if (!token) {
            showToast("Login Required", "Please login to confirm your booking.", "warning");
            $("#loginModal").removeClass("hidden");
            return;
        }

        if (!window.CAR_DATA) {
            showToast("Error", "Car data is missing. Please refresh the page.", "error");
            return;
        }

        const btn = $(this).find('button[type="submit"]');
        const originalText = btn.text();

        // Basic Validation
        if (!validateRoundTripSchedule()) {
            return;
        }

        const pickup = $("#pickup").val();
        const drop = $("#drop").val();
        const custName = $("#custName").val();
        const custPhone = $("#custPhone").val();

        if (!pickup || !drop) {
            showToast("Warning", "Please select pickup and drop locations on the map.", "warning");
            return;
        }
        if (!custName || !custPhone) {
            showToast("Warning", "Please enter your name and mobile number.", "warning");
            return;
        }

        btn.html('<i class="fas fa-spinner fa-spin mr-2"></i> Booking...').prop('disabled', true);

        const tripType = $("#trip_type").val() === "oneway" ? "one_way" : "round_trip";
        const oneWayKm = parseFloat($("#range_km").val() || 0);
        const isAcChecked = $("#acToggle").length > 0 ? ($("#acToggle").is(":checked") ? 1 : 0) : (window.CAR_DATA.is_ac ? 1 : 0);

        // Collect all active multi-location stops
        const stops = (typeof getActiveFrontendStops === "function") ? getActiveFrontendStops() : [];

        // Strip internal DOM references before sending payload
        const cleanStops = stops.map(s => ({ address: s.address, lat: s.lat, lng: s.lng }));

        const payload = {
            car_id: window.CAR_DATA.id,
            trip_type: tripType,
            stay_duration: "short",
            is_ac: isAcChecked,

            // Pickup details
            pickup_address: pickup,
            pickup_lat: $("#pickup_lat").val(),
            pickup_lng: $("#pickup_lng").val(),

            // Multi-location intermediate stops
            stops: cleanStops.length > 0 ? cleanStops : null,

            // Drop details
            drop_address: drop,
            drop_lat: $("#drop_lat").val(),
            drop_lng: $("#drop_lng").val(),

            // Return details (only if round_trip)
            return_pickup_address: tripType === "round_trip" ? $("#return_pickup").val() : null,
            return_pickup_lat: tripType === "round_trip" ? $("#return_pickup_lat").val() : null,
            return_pickup_lng: tripType === "round_trip" ? $("#return_pickup_lng").val() : null,
            return_drop_address: tripType === "round_trip" ? $("#return_drop").val() : null,
            return_drop_lat: tripType === "round_trip" ? $("#return_drop_lat").val() : null,
            return_drop_lng: tripType === "round_trip" ? $("#return_drop_lng").val() : null,

            // Distance
            distance_km: oneWayKm,
            return_km: Math.max(0, parseFloat((parseFloat($("#distance_value").val() || 0) - oneWayKm).toFixed(2))),

            // Schedule
            pickup_date: $("#pickupDate").val(),
            pickup_time: $("#pickupTime").val(),
            return_date: tripType === "round_trip" ? $("#returnDate").val() : null,
            return_time: tripType === "round_trip" ? $("#returnTime").val() : null,

            // Passengers
            passengers: $("#pax").val(),
            bags: $("#bags").val(),
            notes_for_driver: $("#notes").val(),

            // Customer
            customer_name: custName,
            customer_mobile: custPhone,

            // Extras
            coupon_code: $("#coupon").val(),
            waiting_minutes: 0,
            estimated_toll: parseFloat($("#toll_value").val() || 0)
        };

        const headers = {};
        if (token) {
            headers["Authorization"] = "Bearer " + token;
        }

        $.ajax({
            url: "/place-order",
            type: "POST",
            headers: headers,
            contentType: "application/json",
            data: JSON.stringify(payload),
            success: function (res) {
                if (res.status === 1) {
                    showToast("Success", "Booking confirmed! Redirecting...", "success");
                    // Redirect to a success page or home after 2 seconds
                    setTimeout(() => {
                        window.location.href = "/";
                    }, 2000);
                } else {
                    showToast("Error", res.message || "Failed to place order.", "error");
                    btn.text(originalText).prop('disabled', false);
                }
            },
            error: function (xhr) {
                console.error("Booking failed:", xhr.responseText);
                const err = xhr.responseJSON || {};
                const msg = err.error || err.debug || err.message || "Something went wrong while placing the order.";
                showToast("Error", msg, "error");
                btn.text(originalText).prop('disabled', false);
            }
        });
    });

    // ✅ Pre-fill search parameters from URL (at the end to ensure initializations)
    (function prefillFromUrl() {
        const urlParams = new URLSearchParams(window.location.search);
        const urlPickup = urlParams.get('pickup');
        const urlDrop = urlParams.get('destination');
        const urlDate = urlParams.get('date');
        const urlTime = urlParams.get('pickup_time');
        const urlStops = urlParams.get('stops');

        if (urlPickup && $("#pickup").length > 0) $("#pickup").val(urlPickup);
        if (urlDrop && $("#drop").length > 0) $("#drop").val(urlDrop);
        if (urlDate && $("#pickupDate").length > 0) {
            setTimeout(() => {
                const fp = document.querySelector("#pickupDate")._flatpickr;
                if (fp) {
                    fp.setDate(urlDate);
                } else {
                    $("#pickupDate").val(urlDate);
                }
            }, 1000); // Wait for flatpickr init
        }
        if (urlTime && $("#pickupTime").length > 0) {
            $("#pickupTime").val(urlTime);
        }

        // Pre-fill intermediate stops from URL if present
        const deferStopGeocode = Boolean(urlPickup && urlDrop);
        if (urlStops) {
            try {
                const parsedStops = JSON.parse(urlStops);
                if (Array.isArray(parsedStops)) {
                    parsedStops.forEach(s => {
                        if (typeof s === 'string' && s.trim()) {
                            addStopRow(s.trim(), 0, 0, deferStopGeocode);
                        } else if (s && s.address) {
                            addStopRow(s.address, s.lat || 0, s.lng || 0, deferStopGeocode);
                        }
                    });
                }
            } catch (e) {
                urlStops.split('||').forEach(s => {
                    if (s.trim()) addStopRow(s.trim(), 0, 0, deferStopGeocode);
                });
            }
        }

        // 🚀 Auto-trigger routing if both locations are present
        if (urlPickup && urlDrop) {
            const runPrefillRoute = () => {
                if (typeof google === 'undefined' || !google.maps || !google.maps.Geocoder) return;

                geocodeAddress(urlPickup, (pLat, pLng) => {
                    $("#pickup_lat").val(pLat);
                    $("#pickup_lng").val(pLng);
                    applyFrontendPickupBias(pLat, pLng);

                    geocodeAddress(urlDrop, (dLat, dLng) => {
                        $("#drop_lat").val(dLat);
                        $("#drop_lng").val(dLng);

                        if (map) map.setCenter({ lat: pLat, lng: pLng });
                        drawRoute();
                    });
                });
            };

            if (typeof executeWhenGoogleMapsReady === 'function') {
                executeWhenGoogleMapsReady(() => setTimeout(runPrefillRoute, 300));
            } else {
                setTimeout(runPrefillRoute, 1500);
            }
        }
    })();
});