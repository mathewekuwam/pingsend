import requests
import json

s = requests.Session()
URL = "http://127.0.0.1:8001"

print("Registering new user (might fail if already exists)...")
res = s.post(f"{URL}/api/register", json={
    "first_name": "Test",
    "last_name": "User",
    "email": "test@example.com",
    "password": "password123",
    "business_name": "TestCorp",
    "sms_volume": "100",
    "use_case": "Tests"
})
print("Register:", res.status_code, res.text)

print("\nLogging in...")
res = s.post(f"{URL}/api/login", json={
    "email": "test@example.com",
    "password": "password123"
})
print("Login:", res.status_code, res.text)

print("\nFetching Dashboard...")
res = s.get(f"{URL}/api/dashboard")
print("Dashboard status:", res.status_code)
if res.status_code == 200:
    data = res.json()
    print("- Contacts:", len(data.get('contacts', [])))
    print("- Campaigns:", len(data.get('campaigns', [])))
    print("- Templates:", len(data.get('templates', [])))
    print("- Notifications:", len(data.get('notifications', [])))

print("\nCreating Campaign...")
res = s.post(f"{URL}/api/campaigns", json={
    "name": "Promo #1",
    "group": "All Contacts",
    "msg": "Hello, this is a test msg",
    "is_draft": False
})
print("Campaign Create:", res.status_code, res.text)

print("\nFetching Dashboard again...")
res = s.get(f"{URL}/api/dashboard")
if res.status_code == 200:
    data = res.json()
    print("- Campaigns:", len(data.get('campaigns', [])))
    print("- Credits remaining:", data.get('user', {}).get('credits'))
