# Client Portal for RackTables - Technical Specification v1.0
## 1. Overview
- Project: Client Portal
- Language: EN
- Deployment: Separate server (Portal Server)
- Data source: RackTables
- Integration mode: A (read-only SQL access to RackTables DB)
## 2. Goal
Provide a client cabinet where authenticated client users can:
1. View own servers (tag-based ownership)
2. Manage server power via IPMI
3. Open web SSH sessions
4. Build traffic reports for a selected period
## 3. Scope
### In Scope (MVP)
- Client authentication and sessions
- Client-to-tag mapping
- Servers list with search/filter/pagination
- IPMI power actions (status/on/off/cycle/reset)
- Web SSH via backend gateway
- Traffic reports + CSV export
- Audit logs for critical actions
### Out of Scope (MVP)
- Billing
- Ticketing
- Advanced RBAC
- Inventory editing in RackTables
- Mass operations on large server sets
## 4. Architecture
- RackTables Server: existing inventory and tags
- Portal Server: frontend + backend API + service DB
- Read-only SQL user from Portal to RackTables DB
- No inventory duplication as source of truth
## 5. Access Control
Ownership rule (MVP): `ANY tag match`.
A server is visible/actionable for client if:
- intersection(client_tags, server_tags) is not empty
All endpoints with `server_id` must enforce ACL on backend side.
## 6. Functional Requirements
## 6.1 Auth
- Login/password auth
- Password hash: argon2id (preferred) or bcrypt
- Account statuses: active/blocked
- Failed attempts lockout policy
- Session inactivity timeout
## 6.2 Servers List
- Fields: name, ip, location, status/type, tags
- Search: name/ip
- Filter: tag
- Pagination
## 6.3 IPMI Power
Actions:
- status
- on
- off
- cycle
- reset
Requirements:
- Only own servers
- Confirmation for dangerous actions (off/cycle/reset)
- Action result logging (success/fail/timeout/denied)
## 6.4 Web SSH
- Browser terminal via WebSocket gateway
- One-time short-lived token for session start
- Session lifecycle logging (start/stop/fail)
- No credential exposure to frontend
## 6.5 Traffic Reports
Inputs:
- server_id
- from/to
- step (hour/day)
- interface (optional)
Outputs:
- in/out series
- totals
- CSV export
If no data: return valid response with "No traffic data for selected period".
## 7. Non-Functional Requirements
- UI language: English
- p95 response time for servers list <= 2s (up to 1000 client servers)
- TLS enabled
- Rate limit on auth endpoints
- CSRF/XSS/SQLi baseline protection
- Audit retention >= 90 days
## 8. Data Model (Portal DB)
- client_account
- client_account_tag
- client_auth_log
- client_ipmi_action_log
- client_ssh_session_log
- traffic_report_cache (optional)
## 9. API (MVP)
- POST /api/client/auth/login
- POST /api/client/auth/logout
- GET /api/client/me
- GET /api/client/servers
- GET /api/client/servers/{id}
- POST /api/client/servers/{id}/ipmi/power
- POST /api/client/servers/{id}/ssh/session
- GET /api/client/reports/traffic
- GET /api/client/reports/traffic/export?format=csv
## 10. Security Requirements
- Read-only DB user for RackTables
- ACL check for every server-scoped request
- Secrets only in environment/vault
- No secrets in repository
- IP allowlist between Portal and dependencies
## 11. Logging and Audit
Mandatory logging:
- login success/fail/logout
- ipmi power actions
- ssh session start/stop/fail
- report generation/export
Minimal log fields:
- timestamp, client_id, login, action, server_id, result, details, ip, user_agent
## 12. Delivery Plan
- Sprint 1: Auth + ACL + servers list
- Sprint 2: IPMI + audit
- Sprint 3: Web SSH + audit
- Sprint 4: Traffic reports + CSV
- Sprint 5: Hardening + release prep
## 13. Acceptance Criteria
- Client sees only own servers by tags
- Access to чужой server_id returns 403
- IPMI actions work and are logged
- SSH opens only for own servers
- Traffic report builds and exports to CSV
- All critical actions are auditable
