"""Automated HTTP tests for the Laundry Shop Management System (Python standard library only).

Usage: import a fresh database.sql, start the app, then run
    python3 tests/test_app.py http://localhost:8000
"""
import http.cookiejar, re, sys, urllib.error, urllib.parse, urllib.request

BASE = (sys.argv[1] if len(sys.argv) > 1 else 'http://localhost:8000').rstrip('/')
passed = failed = 0

def check(name, cond):
    global passed, failed
    passed, failed = (passed + 1, failed) if cond else (passed, failed + 1)
    print('PASS' if cond else 'FAIL', name)

class Client:
    def __init__(self):
        self.op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
    def req(self, path, data=None):
        try:
            with self.op.open(urllib.request.Request(BASE + path, data=data)) as r:
                return r.status, r.read().decode('utf-8', 'replace'), r.geturl(), r.headers
        except urllib.error.HTTPError as e:
            return e.code, e.read().decode('utf-8', 'replace'), e.geturl(), e.headers
    def get(self, path):
        return self.req(path)
    def token(self, path):
        m = re.search(r'name="csrf" value="([0-9a-f]+)"', self.get(path)[1])
        return m.group(1) if m else ''
    def post(self, path, fields, form_page=None, csrf=True):
        items = list(fields) if isinstance(fields, list) else list(fields.items())
        if csrf:
            items.append(('csrf', self.token(form_page or path)))
        return self.req(path, urllib.parse.urlencode(items).encode())
    def login(self, user, pw):
        return self.post('/login.php', {'username': user, 'password': pw})

card = lambda html, label: (re.search(re.escape(label) + r'</span><strong>([^<]+)</strong>', html) or [None, None])[1]
alert = lambda html: (re.search(r'<div class="alert[^"]*">([^<]+)</div>', html) or [None, ''])[1]

# ---------- Login and access ----------
anon = Client()
check('dashboard redirects to login when signed out', anon.get('/index.php')[2].endswith('/login.php'))
check('wrong password is rejected', 'Wrong username or password' in anon.login('admin', 'nope')[1])
check('login without CSRF token is rejected (400)', anon.post('/login.php', {'username': 'admin', 'password': 'admin123'}, csrf=False)[0] == 400)
staff = Client()
s, html, url, _ = staff.login('staff', 'staff123')
check('staff can log in', url.endswith('/index.php') and 'Jose Ramos' in html)
check('staff cannot open reports (403)', staff.get('/reports.php')[0] == 403)
check('staff cannot open services (403)', staff.get('/services.php')[0] == 403)
check('staff menu hides admin links', 'reports.php' not in html)
admin = Client()
s, html, url, _ = admin.login('admin', 'admin123')
check('admin can log in', 'Maria Santos' in html and 'reports.php' in html)

# ---------- Dashboard ----------
check('in process card = 4', card(html, 'In process') == '4')
check('ready for pickup card = 2', card(html, 'Ready for pickup') == '2')
check('late orders card = 1', card(html, 'Late orders') == '1')
check('unpaid balances card', card(html, 'Unpaid balances') == '₱1,125.75')
check('express order listed first in work queue', html.index('LS-000006') < html.index('LS-000004'))
check('unclaimed warning for old ready order', 'Unclaimed 8 days' in html)

# ---------- Customers ----------
s, html, url, _ = staff.post('/customer_form.php', {'full_name': 'Test', 'phone': '12345', 'address': ''})
check('invalid phone rejected', 'valid mobile number' in html)
s, html, url, _ = staff.post('/customer_form.php', {'full_name': 'Dup', 'phone': '09171234567', 'address': ''})
check('duplicate phone rejected', 'already uses this phone' in html)
s, html, url, _ = staff.post('/customer_form.php?back=order', {'full_name': 'Nina <b>Ocampo</b>', 'phone': '0917-555-1212', 'address': 'Purok 5'})
check('new customer redirects to new order with customer selected', 'order_form.php?customer_id=7' in url and 'selected>Nina &lt;b&gt;Ocampo&lt;/b&gt;' in html)
check('customer search works', 'Nina &lt;b&gt;Ocampo' in staff.get('/customers.php?q=555')[1])

# ---------- New order ----------
def order(fields_items, client=staff):
    return client.post('/order_form.php', fields_items)
s, html, url, _ = order([('customer_id', '7'), ('service_id[]', ''), ('qty[]', ''), ('discount', '0'), ('down', '0'), ('method', 'cash')])
check('order without items rejected', 'at least one service' in html)
s, html, url, _ = order([('customer_id', '7'), ('service_id[]', '3'), ('qty[]', '2.5'), ('discount', '0'), ('down', '0'), ('method', 'cash')])
check('fractional pieces rejected', 'whole number' in html)
s, html, url, _ = order([('customer_id', '7'), ('service_id[]', '1'), ('qty[]', '2'), ('discount', '0'), ('down', '500'), ('method', 'cash')])
check('down payment above total rejected', 'cannot be negative or more than the total' in html)
s, html, url, _ = order([('customer_id', '7'), ('express', '1'), ('service_id[]', '1'), ('qty[]', '2.2'), ('service_id[]', '3'), ('qty[]', '6'),
                         ('service_id[]', ''), ('qty[]', ''), ('discount', '15'), ('down', '100'), ('method', 'gcash'), ('notes', 'No softener')])
check('order saved and redirected', 'order_view.php?id=9' in url and 'LS-000009 saved' in html)
check('minimum weight applied (2.2 kg charged as 3)', '(minimum)' in html and '₱105.00' in html)
check('express fee 50% of 195 = 97.50', '₱97.50' in html)
check('total 195 + 97.50 - 15 = 277.50', '₱277.50' in html)
check('balance after 100 down = 177.50', '₱177.50' in html)

# ---------- Workflow ----------
s, html, url, _ = staff.post('/order_view.php?id=9', {'action': 'claim'})
check('cannot claim before ready', 'Only orders that are ready' in alert(html))
for stage in ['Washing', 'Drying', 'Folding', 'Ready for pickup']:
    s, html, url, _ = staff.post('/order_view.php?id=9', {'action': 'advance'})
    check(f'advance to {stage}', f'is now: {stage}' in alert(html))
s, html, url, _ = staff.post('/order_view.php?id=9', {'action': 'claim'})
check('cannot release with balance', 'collect the balance of ₱177.50' in alert(html))
s, html, url, _ = staff.post('/order_view.php?id=9', {'action': 'pay', 'amount': '200', 'method': 'cash'})
check('overpayment rejected', 'more than the balance' in alert(html))
s, html, url, _ = staff.post('/order_view.php?id=9', {'action': 'pay', 'amount': '177.50', 'method': 'cash'})
check('full payment recorded', 'fully paid' in alert(html))
s, html, url, _ = staff.post('/order_view.php?id=9', {'action': 'claim'})
check('released to customer', 'released to the customer' in alert(html) and 'This order is closed' in html)
check('history shows 6 stages', html.count('<span class="muted small">Jose Ramos</span></td>') >= 6)
s, html, url, _ = staff.post('/order_view.php?id=9', {'action': 'advance'}, form_page='/order_form.php')  # closed orders show no forms
check('claimed order cannot advance', 'cannot move' in alert(html))

# advance from dashboard returns to dashboard
s, html, url, _ = staff.post('/order_view.php?id=5', {'action': 'advance', 'back': 'index'}, form_page='/index.php')
check('advance from dashboard redirects back', url.endswith('/index.php') and 'LS-000005 is now: Drying' in html)
s, html, url, _ = staff.post('/order_view.php?id=6', {'action': 'cancel'})
check('cannot cancel order with payment', 'already has a payment' in alert(html))
s, html, url, _ = staff.post('/order_view.php?id=7', {'action': 'cancel'})
check('cancel unpaid order', 'was cancelled' in alert(html))
check('cancelled order dimmed in list', 'class="disabled"' in staff.get('/orders.php')[1])

# ---------- Lists and filters ----------
check('filter ready orders', staff.get('/orders.php?status=ready')[1].count('order_view.php?id=') == 2)
check('filter late orders', 'LS-000004' in staff.get('/orders.php?status=late')[1])
check('search by order number', staff.get('/orders.php?q=LS-000003')[1].count('order_view.php?id=') == 1)
s, html, url, _ = staff.get('/receipt.php?id=9')
check('claim slip renders', 'CLAIM SLIP' in html and 'LS-000009' in html and 'Balance: ₱0.00' in html)
check('missing order gives 404', staff.get('/order_view.php?id=999')[0] == 404)
check('XSS escaped in orders list', '<b>Ocampo</b>' not in staff.get('/orders.php')[1])

# ---------- Services and reports ----------
s, html, url, _ = admin.post('/service_form.php', {'name': 'Bag Cleaning', 'unit': 'piece', 'price': '0', 'min_qty': '1', 'is_active': '1'})
check('service with zero price rejected', 'greater than zero' in html)
s, html, url, _ = admin.post('/service_form.php', {'name': 'Bag Cleaning', 'unit': 'piece', 'price': '200', 'min_qty': '1', 'is_active': '1'})
check('service added', url.endswith('/services.php') and 'Bag Cleaning' in html)
check('new service appears on order form', 'Bag Cleaning' in staff.get('/order_form.php')[1])
check('hidden service not on order form', 'Shoe Cleaning' not in staff.get('/order_form.php')[1])
s, html, url, _ = admin.get('/reports.php?from=2000-01-01&to=2100-12-31')
check('report total collected', card(html, 'Collected') == '₱1,677.00')
check('report GCash total', card(html, 'GCash') == '₱747.00')
s, csvtext, url, h = admin.get('/reports.php?from=2000-01-01&to=2100-12-31&export=csv')
check('CSV export', h.get('Content-Type', '').startswith('text/csv') and csvtext.startswith('Date,Payments,Cash,GCash,Card,Total'))
check('logout works', admin.get('/logout.php')[2].endswith('/login.php') and admin.get('/index.php')[2].endswith('/login.php'))

print(f'\n{passed} passed, {failed} failed')
sys.exit(1 if failed else 0)
