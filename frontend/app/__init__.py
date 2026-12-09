import os
import time
from datetime import datetime
from flask import Flask

app = Flask(__name__)
app.config['SECRET_KEY'] = 'your_secret_key'

@app.context_processor
def inject_asset_version():
    try:
        static_js = os.path.join(app.root_path, 'static', 'js', 'app.js')
        mtime = int(os.path.mtime(static_js))
    except Exception:
        mtime = int(time.time())
    return dict(asset_version=mtime)

@app.template_filter('short_place')
def short_place_filter(value, max_len=34):
    if not value:
        return ''
    text = str(value).strip()
    parts = [p.strip() for p in text.split(',') if p.strip()]
    if not parts:
        return text[:max_len]
    first = parts[0]
    if len(first) <= max_len:
        if len(parts) > 1 and (len(first) + len(parts[1]) + 2) <= max_len:
            return f"{first}, {parts[1]}"
        return first
    return first[:max_len - 1].rstrip() + '…'

@app.template_filter('fmt_time')
def fmt_time_filter(value):
    if not value:
        return '--:--'
    s = str(value).strip()
    for fmt in ('%H:%M:%S', '%H:%M'):
        try:
            return datetime.strptime(s[:8], fmt).strftime('%I:%M %p')
        except Exception:
            pass
    return s[:5]

@app.template_filter('fmt_date')
def fmt_date_filter(value):
    if not value:
        return ''
    s = str(value).strip()[:10]
    try:
        return datetime.strptime(s, '%Y-%m-%d').strftime('%d %b %Y')
    except Exception:
        return s

from app import routes
