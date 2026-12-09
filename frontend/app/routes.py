from app import app
from flask import render_template, request, jsonify, Response
from datetime import datetime, timezone, timedelta
import requests
import json
from config import API_BASE_URL

IST_TZ = timezone(timedelta(hours=5, minutes=30))
_api_session = requests.Session()

def _ist_today_str():
    return datetime.now(IST_TZ).strftime('%Y-%m-%d')

def _forward_headers():
    headers = {'Content-Type': 'application/json', 'Accept': 'application/json'}
    auth_header = request.headers.get('Authorization')
    if auth_header:
        headers['Authorization'] = auth_header
    elif request.args.get('token'):
        headers['Authorization'] = f"Bearer {request.args.get('token')}"
    return headers

def _proxy_api(method, path, **kwargs):
    try:
        resp = _api_session.request(method, f"{API_BASE_URL}/{path.lstrip('/')}", headers=_forward_headers(), timeout=15, **kwargs)
        try:
            data = resp.json()
        except ValueError:
            data = {"status": 0, "message": "Invalid response from API"}
        return jsonify(data), resp.status_code
    except Exception as e:
        print(f"PROXY ERROR [{method} {path}]:", e)
        return jsonify({"status": 0, "message": "Unable to reach booking server. Please try again."}), 502

def _safe_get_json(url, params=None, timeout=10):
    try:
        r = _api_session.get(url, params=params, timeout=timeout)
        return r.json()
    except Exception as e:
        print(f"API GET ERROR [{url}]:", e)
        return {}

def _fetch_daily_routes():
    payload = _safe_get_json(f"{API_BASE_URL}/daily-rides/routes", timeout=10)
    if payload.get("status") == 1:
        return payload.get("data", []), payload.get("meta", {})
    return [], {}


# ======================
# HOME PAGE
# ======================
@app.route('/')
def index():
    cars = []
    sliders = []
    daily_routes = []
    daily_meta = {}
    today_trips = []
    today_iso = _ist_today_str()

    # Fetch sequentially over keep-alive session so single-threaded local PHP artisan server never queues/times out
    data_cars = _safe_get_json(f"{API_BASE_URL}/cars")
    data_sliders = _safe_get_json(f"{API_BASE_URL}/sliders")
    data_routes = _safe_get_json(f"{API_BASE_URL}/daily-rides/routes")
    data_trips = _safe_get_json(f"{API_BASE_URL}/daily-rides/trips", {"journey_date": today_iso})

    if data_cars.get("status") == 1:
        cars = data_cars.get("data", [])
    if data_sliders.get("status") == 1:
        sliders = (data_sliders.get("data") or {}).get("data", [])
    if data_routes.get("status") == 1:
        daily_routes = data_routes.get("data", [])
        daily_meta = data_routes.get("meta", {})
    if data_trips.get("status") == 1:
        today_trips = [t for t in data_trips.get("data", []) if (t.get("available_seats_count") or 0) > 0][:6]

    return render_template(
        'index.html',
        cars=cars,
        sliders=sliders,
        daily_routes=daily_routes,
        daily_meta=daily_meta,
        today_trips=today_trips,
        today_iso=today_iso,
        active_nav='home',
        api_base_url=API_BASE_URL
    )



# ======================
# LOGIN / REGISTER (MOBILE + PASSWORD)
# ======================
@app.route('/login', methods=['POST'])
def login():
    try:
        payload = request.get_json()

        if not payload:
            return jsonify({
                "status": 0,
                "message": "Invalid request data"
            }), 400

        mobile = payload.get("mobile")
        password = payload.get("password")

        if not mobile or not password:
            return jsonify({
                "status": 0,
                "message": "Mobile and password are required"
            }), 422

        # 🔥 Laravel API call
        api_payload = {
            "mobile": mobile,
            "password": password
        }
        if payload.get("name"):
            api_payload["name"] = payload.get("name")

        response = requests.post(
            f"{API_BASE_URL}/loginOrRegister",
            json=api_payload,
            timeout=10
        )

        try:
            data = response.json()
        except ValueError:
            print("LOGIN API ERROR: non-json response", response.status_code, response.text)
            return jsonify({"status": 0, "message": "Invalid response from auth API"}), 502

        return jsonify(data), response.status_code

    except Exception as e:
        print("LOGIN API ERROR:", e)
        return jsonify({
            "status": 0,
            "message": "Login failed"
        }), 500




# ======================
# CAR DETAIL PAGE
# ======================
@app.route('/car-rental/<int:car_id>')
def car_detail(car_id):

    # 👉 Your backend WORKING API is POST /carDetails
    api_url = f"{API_BASE_URL}/carDetails"

    try:
        response = requests.post(api_url, json={"car_id": car_id}, timeout=10)
        data = response.json()

        if data.get("status") != 1 or not data.get("data"):
            return render_template(
                'car_rental/car_detail.html',
                car=None,
                error="Car not found.",
                api_base_url=API_BASE_URL
            ), 404

        car = data["data"]

    except Exception as e:
        print("CAR DETAIL API ERROR:", e)
        return render_template(
            'car_rental/car_detail.html',
            car=None,
            error="Failed to load car details.",
            api_base_url=API_BASE_URL
        ), 502

    # ======================
    # 🔥 JSON STRING → PYTHON OBJECT (IMPORTANT)
    # ======================
    def safe_json(value, default):
        try:
            if isinstance(value, str):
                return json.loads(value)
            return value if value is not None else default
        except Exception:
            return default

    # Normalize JSON fields (If they are dicts, convert to values list)
    for field in ["recent_reviews", "trip_policies", "why_book_us", "booking_includes"]:
        val = safe_json(car.get(field), [])
        if isinstance(val, dict):
            car[field] = list(val.values())
        else:
            car[field] = val

    # ======================
    # NORMALIZE SIMPLE FIELDS
    # ======================
    car["is_ac"] = int(car.get("is_ac", 0))
    car["rating_value"] = float(car.get("rating_value", 0))
    car["rating_count"] = int(car.get("rating_count", 0))
    car["min_trip_amount"] = float(car.get("min_trip_amount") or 0)

    # ✅ NO MEDIA_BASE_URL
    # API already gives full image URL
    # car["car_photos"] stays as-is

    return render_template(
        'car_rental/car_detail.html',
        car=car,
        api_base_url=API_BASE_URL
    )


# ======================
# CALCULATE CHARGES PROXY
# ======================
@app.route('/calculate-charges', methods=['POST'])
def calculate_charges():
    try:
        payload = request.get_json()
        if not payload:
            return jsonify({"status": 0, "message": "Invalid request data"}), 400

        api_url = f"{API_BASE_URL}/calculate-charges"
        response = requests.post(api_url, json=payload, timeout=10)
        
        try:
            data = response.json()
        except ValueError:
            return jsonify({
                "status": 0, 
                "message": "Invalid response from API",
                "debug": response.text[:500]
            }), 502

        return jsonify(data), response.status_code

    except Exception as e:
        print("CALCULATE CHARGES API ERROR:", e)
        return jsonify({"status": 0, "message": "Failed to calculate charges"}), 500


# ======================
# PLACE ORDER PROXY
# ======================
@app.route('/place-order', methods=['POST'])
def place_order():
    try:
        payload = request.get_json()
        if not payload:
            return jsonify({"status": 0, "message": "Invalid request data"}), 400

        api_url = f"{API_BASE_URL}/cab-orders"
        
        # Forward the bearer token if it exists (for logged-in users)
        headers = {'Content-Type': 'application/json'}
        auth_header = request.headers.get('Authorization')
        if auth_header:
            headers['Authorization'] = auth_header

        response = requests.post(api_url, json=payload, headers=headers, timeout=15)
        
        try:
            data = response.json()
        except ValueError:
            return jsonify({
                "status": 0, 
                "message": "Invalid response from API",
                "debug": response.text[:500]
            }), 502

        return jsonify(data), response.status_code

    except Exception as e:
        print("PLACE ORDER API ERROR:", e)
        return jsonify({"status": 0, "message": "Failed to place order"}), 500



# ======================
# CAR LISTING / SEARCH RESULTS
# ======================
@app.route('/search-results')
def search_results():
    cars = []
    car_types = []
    try:
        # Fetch search parameters
        pickup = request.args.get('pickup', '')
        destination = request.args.get('destination', '')
        date = request.args.get('date', '')
        pickup_time = request.args.get('pickup_time', '')
        selected_type = request.args.get('car_type_id', '')

        # Fetch Cars from Laravel API (with optional filter)
        car_api_url = f"{API_BASE_URL}/cars"
        if selected_type:
            car_api_url += f"?car_type_id={selected_type}"
            
        response = requests.get(car_api_url, timeout=10)
        data = response.json()
        
        if data.get("status") == 1:
            cars = data.get("data", [])

        # Fetch Car Types for sidebar filters
        type_response = requests.get(f"{API_BASE_URL}/car-types", timeout=10)
        type_data = type_response.json()
        if type_data.get("status") == 1:
            car_types = type_data.get("data", [])
            
    except Exception as e:
        print("SEARCH RESULTS API ERROR:", e)

    return render_template('car_listing/index.html', cars=cars, car_types=car_types, api_base_url=API_BASE_URL)


@app.route('/proxy/filter-cars')
def filter_cars():
    try:
        params = request.args.to_dict()
        response = requests.get(f"{API_BASE_URL}/car-filter", params=params, timeout=10)
        return jsonify(response.json())
    except Exception as e:
        print("FILTER API ERROR:", e)
        return jsonify({"status": 0, "message": str(e)}), 500


# ======================
# DAILY SHARED RIDES & INDIVIDUAL SEAT BOOKING PAGES
# ======================
@app.route('/daily-rides')
def daily_rides_search():
    daily_routes, daily_meta = _fetch_daily_routes()
    today_iso = _ist_today_str()
    journey_date = request.args.get('journey_date') or today_iso
    route_id = request.args.get('route_id', '')
    from_q = request.args.get('from', '').strip()
    to_q = request.args.get('to', '').strip()
    pax = request.args.get('passengers', '1')

    has_query = bool(route_id or from_q or to_q or request.args.get('journey_date'))
    return render_template(
        'daily_rides/search.html',
        daily_routes=daily_routes,
        daily_meta=daily_meta,
        today_iso=today_iso,
        journey_date=journey_date,
        selected_route_id=route_id,
        from_q=from_q,
        to_q=to_q,
        passengers=pax,
        active_nav='daily_rides',
        title="Daily Shared Rides & Seat Booking | SBD Tour and Travels",
        meta_description="Book individual passenger seats on daily fixed-route shared rides across villages, towns, and railway stations with SBD Tour and Travels.",
        canonical_url=request.base_url,
        robots_noindex=has_query,
        api_base_url=API_BASE_URL
    )


@app.route('/daily-rides/<slug>')
def daily_ride_seo_route(slug):
    daily_routes, daily_meta = _fetch_daily_routes()
    matched = next((r for r in daily_routes if r.get('slug') == slug), None)
    if not matched:
        return render_template('404.html', api_base_url=API_BASE_URL), 404

    today_iso = _ist_today_str()
    trips = []
    try:
        res = requests.get(
            f"{API_BASE_URL}/daily-rides/trips",
            params={"route_id": matched['id'], "journey_date": today_iso},
            timeout=8
        )
        if res.json().get("status") == 1:
            trips = res.json().get("data", [])
    except Exception as e:
        print("DAILY RIDE SEO TRIPS ERROR:", e)

    title = f"{matched.get('from_location')} to {matched.get('to_location')} Daily Ride Seat Booking | SBD Booking"
    meta_desc = (
        f"Book individual seats on daily {matched.get('from_location')} to {matched.get('to_location')} "
        f"shared rides starting from ₹{int(round(matched.get('min_fare') or matched.get('default_fare') or 0))}. Live seat availability and instant confirmation."
    )
    return render_template(
        'daily_rides/route_seo.html',
        route=matched,
        daily_routes=daily_routes,
        daily_meta=daily_meta,
        trips=trips,
        today_iso=today_iso,
        active_nav='daily_rides',
        title=title,
        meta_description=meta_desc,
        canonical_url=request.base_url,
        api_base_url=API_BASE_URL
    )


@app.route('/daily-rides/trip/<int:trip_id>')
def daily_ride_seat_selection(trip_id):
    return render_template(
        'daily_rides/seat_selection.html',
        trip_id=trip_id,
        active_nav='daily_rides',
        hide_mobile_bottom_nav=True,
        title="Select Seats & Passenger Checkout | SBD Booking",
        robots_noindex=True,
        api_base_url=API_BASE_URL
    )


@app.route('/daily-rides/booking/<booking_number>')
def daily_ride_booking_confirmation(booking_number):
    return render_template(
        'daily_rides/confirmation.html',
        booking_number=booking_number,
        active_nav='daily_rides',
        title=f"Ticket {booking_number} | SBD Booking",
        robots_noindex=True,
        api_base_url=API_BASE_URL
    )


@app.route('/sitemap.xml')
def sitemap_xml():
    daily_routes, _ = _fetch_daily_routes()
    base = request.url_root.rstrip('/')
    urls = [
        f"{base}/",
        f"{base}/daily-rides",
        f"{base}/about",
        f"{base}/blogs",
        f"{base}/help",
        f"{base}/contact",
    ]
    for r in daily_routes:
        if r.get('slug'):
            urls.append(f"{base}/daily-rides/{r['slug']}")

    xml = ['<?xml version="1.0" encoding="UTF-8"?>', '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">']
    for u in urls:
        xml.append(f"  <url><loc>{u}</loc><changefreq>daily</changefreq></url>")
    xml.append('</urlset>')
    return Response("\n".join(xml), mimetype='application/xml')


# ======================
# DAILY RIDES API PROXIES
# ======================
@app.route('/proxy/daily-rides/routes')
def proxy_dr_routes():
    return _proxy_api('GET', 'daily-rides/routes')

@app.route('/proxy/daily-rides/dates')
def proxy_dr_dates():
    return _proxy_api('GET', 'daily-rides/dates', params=request.args.to_dict())

@app.route('/proxy/daily-rides/trips')
def proxy_dr_trips():
    return _proxy_api('GET', 'daily-rides/trips', params=request.args.to_dict())

@app.route('/proxy/daily-rides/trips/<int:trip_id>')
def proxy_dr_trip_detail(trip_id):
    return _proxy_api('GET', f'daily-rides/trips/{trip_id}')

@app.route('/proxy/daily-rides/trips/<int:trip_id>/seat-availability')
def proxy_dr_seat_availability(trip_id):
    return _proxy_api('GET', f'daily-rides/trips/{trip_id}/seat-availability')

@app.route('/proxy/daily-rides/calculate-fare', methods=['POST'])
def proxy_dr_calculate_fare():
    return _proxy_api('POST', 'daily-rides/calculate-fare', json=request.get_json() or {})

@app.route('/proxy/daily-rides/holds', methods=['POST'])
def proxy_dr_holds():
    return _proxy_api('POST', 'daily-rides/holds', json=request.get_json() or {})

@app.route('/proxy/daily-rides/holds/release', methods=['POST'])
def proxy_dr_holds_release():
    return _proxy_api('POST', 'daily-rides/holds/release', json=request.get_json() or {})

@app.route('/proxy/daily-rides/bookings', methods=['POST'])
def proxy_dr_create_booking():
    return _proxy_api('POST', 'daily-rides/bookings', json=request.get_json() or {})

@app.route('/proxy/daily-rides/bookings/<booking_number>/confirm-payment', methods=['POST'])
def proxy_dr_confirm_payment(booking_number):
    return _proxy_api('POST', f'daily-rides/bookings/{booking_number}/confirm-payment', json=request.get_json() or {})

@app.route('/proxy/daily-rides/bookings/<booking_number>')
def proxy_dr_booking_detail(booking_number):
    return _proxy_api('GET', f'daily-rides/bookings/{booking_number}', params=request.args.to_dict())

@app.route('/proxy/daily-rides/bookings/<booking_number>/cancellation-preview')
def proxy_dr_cancellation_preview(booking_number):
    return _proxy_api('GET', f'daily-rides/bookings/{booking_number}/cancellation-preview', params=request.args.to_dict())

@app.route('/proxy/daily-rides/bookings/<booking_number>/cancel', methods=['POST'])
def proxy_dr_cancel_booking(booking_number):
    return _proxy_api('POST', f'daily-rides/bookings/{booking_number}/cancel', json=request.get_json() or {})

@app.route('/proxy/daily-rides/my-bookings')
def proxy_dr_my_bookings():
    return _proxy_api('GET', 'daily-rides/my-bookings', params=request.args.to_dict())

@app.route('/proxy/daily-rides/bookings/<booking_number>/ticket')
def proxy_dr_download_ticket(booking_number):
    try:
        res = requests.get(
            f"{API_BASE_URL}/daily-rides/bookings/{booking_number}/ticket",
            headers=_forward_headers(),
            params={k: v for k, v in request.args.items() if k != 'token'},
            timeout=20,
            stream=True
        )
        if res.status_code == 200:
            return Response(
                res.iter_content(chunk_size=4096),
                content_type=res.headers.get('content-type', 'application/pdf'),
                headers={
                    'Content-Disposition': res.headers.get('content-disposition', f'inline; filename="Ticket-{booking_number}.pdf"')
                }
            )
        return render_template('404.html', api_base_url=API_BASE_URL), res.status_code
    except Exception as e:
        print("TICKET PROXY ERROR:", e)
        return render_template('404.html', api_base_url=API_BASE_URL), 500


# ======================
# BOOKINGS PAGE
# ======================
@app.route('/bookings')
def bookings():
    return render_template('bookings/index.html', active_nav='bookings', robots_noindex=True, api_base_url=API_BASE_URL)


# ======================
# ABOUT US PAGE
# ======================
@app.route('/about')
def about():
    return render_template('about/index.html', title="About Us | SBD Tour and Travels", api_base_url=API_BASE_URL)


# ======================
# HELP / FAQ PAGE
# ======================
@app.route('/help')
def help_page():
    return render_template('help/index.html', title="Help & Support | SBD Tour and Travels", api_base_url=API_BASE_URL)


# ======================
# CONTACT US PAGE
# ======================
@app.route('/contact')
def contact():
    return render_template('contact/index.html', title="Contact Us | SBD Tour and Travels", api_base_url=API_BASE_URL)


# ======================
# CONTACT API PROXY (Public)
# ======================
@app.route('/proxy/contact', methods=['POST'])
def contact_api_proxy():
    try:
        payload = request.get_json()
        if not payload:
            return jsonify({"status": 0, "message": "Invalid request data"}), 400

        api_url = f"{API_BASE_URL}/contact"
        response = requests.post(api_url, json=payload, timeout=10)

        try:
            data = response.json()
        except ValueError:
            print("CONTACT API PROXY ERROR: non-json response", response.status_code, response.text)
            return jsonify({
                "status": 0,
                "message": "Invalid response from API",
                "debug": response.text[:500]
            }), 502

        return jsonify(data), response.status_code

    except Exception as e:
        print("CONTACT API PROXY ERROR:", e)
        return jsonify({"status": 0, "message": "Failed to submit contact message"}), 500


# ======================
# MY ORDERS PROXY (Authenticated)
# ======================
@app.route('/proxy/my-orders')
def my_orders():
    try:
        headers = {
            'Content-Type': 'application/json',
            'Accept': 'application/json'
        }
        auth_header = request.headers.get('Authorization')
        if auth_header:
            headers['Authorization'] = auth_header

        params = request.args.to_dict()
        api_url = f"{API_BASE_URL}/cab-orders"

        response = requests.get(api_url, headers=headers, params=params, cookies=request.cookies, timeout=15)

        try:
            data = response.json()
        except ValueError:
            return jsonify({
                "status": 0,
                "message": "Invalid response from API",
                "debug": response.text[:500]
            }), 502

        return jsonify(data), response.status_code

    except Exception as e:
        print("MY ORDERS PROXY ERROR:", e)
        return jsonify({"status": 0, "message": "Failed to fetch orders"}), 500


# ======================
# CANCEL ORDER PROXY (Authenticated)
# ======================
@app.route('/proxy/cancel-order/<order_number>', methods=['POST'])
def cancel_order(order_number):
    try:
        headers = {
            'Content-Type': 'application/json',
            'Accept': 'application/json'
        }
        auth_header = request.headers.get('Authorization')
        if auth_header:
            headers['Authorization'] = auth_header

        api_url = f"{API_BASE_URL}/cab-orders/{order_number}/cancel"
        response = requests.post(api_url, headers=headers, cookies=request.cookies, timeout=15)

        try:
            data = response.json()
        except ValueError:
            return jsonify({
                "status": 0,
                "message": "Invalid response from API"
            }), 502

        return jsonify(data), response.status_code

    except Exception as e:
        print("CANCEL ORDER PROXY ERROR:", e)
        return jsonify({"status": 0, "message": "Failed to cancel order"}), 500


# ======================
# ORDER DETAIL PROXY (Public)
# ======================
@app.route('/proxy/order-detail/<order_number>')
def order_detail_proxy(order_number):
    try:
        headers = {'Content-Type': 'application/json'}
        auth_header = request.headers.get('Authorization')
        if auth_header:
            headers['Authorization'] = auth_header

        api_url = f"{API_BASE_URL}/cab-orders/{order_number}"
        response = requests.get(api_url, headers=headers, timeout=10)

        try:
            data = response.json()
        except ValueError:
            return jsonify({"status": 0, "message": "Invalid response"}), 502

        return jsonify(data), response.status_code

    except Exception as e:
        print("ORDER DETAIL PROXY ERROR:", e)
        return jsonify({"status": 0, "message": "Failed to fetch order"}), 500


# ======================
# BLOGS SECTION
# ======================
@app.route('/blogs')
def blogs_index():
    page = request.args.get('page', 1, type=int)
    category_slug = request.args.get('category', '')
    search = request.args.get('search', '')
    
    blogs_data = {}
    categories = []
    
    try:
        # Fetch active blogs
        params = {
            'page': page,
            'category': category_slug,
            'search': search
        }
        res_blogs = requests.get(f"{API_BASE_URL}/blogs", params=params, timeout=10)
        if res_blogs.status_code == 200:
            blogs_data = res_blogs.json().get('data', {})
        
        # Fetch categories for widget
        res_cats = requests.get(f"{API_BASE_URL}/blogs/categories", timeout=10)
        if res_cats.status_code == 200:
            categories = res_cats.json().get('data', [])
            
    except Exception as e:
        print("FRONTEND BLOGS LIST ERROR:", e)
        
    return render_template(
        'blogs/index.html',
        blogs_data=blogs_data,
        categories=categories,
        search=search,
        active_category_slug=category_slug,
        api_base_url=API_BASE_URL
    )

@app.route('/blogs/<slug>')
def blog_detail(slug):
    blog = None
    comments = []
    tags = []
    related = []
    categories = []
    
    try:
        # Fetch blog details
        res_blog = requests.get(f"{API_BASE_URL}/blogs/{slug}", timeout=10)
        if res_blog.status_code == 200:
            payload = res_blog.json().get('data', {})
            blog = payload.get('blog')
            comments = payload.get('comments', [])
            tags = payload.get('tags', [])
            related = payload.get('related', [])
            
        # Fetch categories for sidebar widget
        res_cats = requests.get(f"{API_BASE_URL}/blogs/categories", timeout=10)
        if res_cats.status_code == 200:
            categories = res_cats.json().get('data', [])
            
    except Exception as e:
        print("FRONTEND BLOG DETAIL ERROR:", e)
        
    if not blog:
        return render_template('404.html', api_base_url=API_BASE_URL), 404
        
    return render_template(
        'blogs/detail.html',
        blog=blog,
        comments=comments,
        tags=tags,
        related=related,
        categories=categories,
        api_base_url=API_BASE_URL
    )

@app.route('/proxy/blogs/<int:blog_id>/comment', methods=['POST'])
def submit_blog_comment(blog_id):
    try:
        payload = request.get_json()
        if not payload:
            return jsonify({"status": 0, "message": "Invalid request data"}), 400
            
        res = requests.post(f"{API_BASE_URL}/blogs/{blog_id}/comment", json=payload, timeout=10)
        try:
            data = res.json()
        except ValueError:
            return jsonify({"status": 0, "message": "Invalid API response"}), 502
            
        return jsonify(data), res.status_code
        
    except Exception as e:
        print("COMMENT PROXY ERROR:", e)
        return jsonify({"status": 0, "message": "Failed to submit comment"}), 500


# ======================
# SEO LANDING PAGES SECTION
# ======================
@app.route('/page/<slug>')
def seo_page_detail(slug):
    page = None
    extended_data = {}
    related_blogs = []
    related_pages = []
    related_routes = []
    categories = []
    
    try:
        # Fetch SEO page details
        res = requests.get(f"{API_BASE_URL}/seo-page/{slug}", timeout=10)
        if res.status_code == 200:
            payload = res.json().get('data', {})
            page = payload.get('page')
            extended_data = payload.get('extended_data', {})
            related_blogs = payload.get('related_blogs', [])
            related_pages = payload.get('related_pages', [])
            related_routes = payload.get('related_routes', [])
            categories = payload.get('categories', [])
            
    except Exception as e:
        print("FRONTEND SEO PAGE DETAIL ERROR:", e)
        
    if not page:
        return render_template('404.html', api_base_url=API_BASE_URL), 404
        
    title = page.get('meta_title') or page.get('title') if page else None
    meta_description = page.get('meta_description') or page.get('short_description') if page else None
    meta_keywords = page.get('meta_keywords') if page else None
    canonical_url = page.get('canonical_url') if page else None
    schema_type = page.get('schema_type') if page else None

    return render_template(
        'seo/detail.html',
        page=page,
        extended_data=extended_data,
        related_blogs=related_blogs,
        related_pages=related_pages,
        related_routes=related_routes,
        categories=categories,
        title=title,
        meta_description=meta_description,
        meta_keywords=meta_keywords,
        canonical_url=canonical_url,
        schema_type=schema_type,
        api_base_url=API_BASE_URL
    )


# ======================
# INVOICE DOWNLOAD PROXY
# ======================
@app.route('/invoice/<order_id>')
def download_invoice(order_id):
    clean_id = order_id.strip().replace(' ', '-')
    stream = request.args.get('stream', '1')

    # Query API backend
    api_url = f"{API_BASE_URL}/invoice/{clean_id}"
    if stream:
        api_url += f"?stream={stream}"

    try:
        res = requests.get(api_url, timeout=20, stream=True)

        if res.status_code == 200:
            from flask import Response
            return Response(
                res.iter_content(chunk_size=4096),
                content_type=res.headers.get('content-type', 'application/pdf'),
                headers={
                    'Content-Disposition': res.headers.get('content-disposition', f'inline; filename="Invoice-{clean_id}.pdf"')
                }
            )
        return render_template('404.html', api_base_url=API_BASE_URL), 404
    except Exception as e:
        print("INVOICE PROXY ERROR:", e)
        return render_template('404.html', api_base_url=API_BASE_URL), 500


# ======================
# 404 PAGE
# ======================
@app.errorhandler(404)
def not_found(e):
    return render_template('404.html', api_base_url=API_BASE_URL), 404
