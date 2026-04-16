
3. Install Required Software
4. Basic Security
5. Clone Application
6. Environment File
Create .env in app root:
7. Nginx Config
Create /etc/nginx/sites-available/client-portal and enable site.
Minimal template:
Enable + test:
8. TLS Certificate
9. Service Setup (if SSH gateway is separate process)
Supervisor config example:
/etc/supervisor/conf.d/portal-ssh-gateway.conf
Apply:
10. RackTables DB Read-Only User
On DB server, create read-only user limited by Portal Server IP:
CREATE USER 'rt_readonly'@'PORTAL_PRIVATE_IP' IDENTIFIED BY 'strong_password';
GRANT SELECT ON racktables.* TO 'rt_readonly'@'PORTAL_PRIVATE_IP';
FLUSH PRIVILEGES;
11. Post-Deploy Checklist
HTTPS opens correctly
Client login works
Servers list loads from RackTables
Unauthorized server access returns 403
IPMI actions logged
SSH session opens/closes correctly
Traffic report and CSV export work
12. Update Procedure
cd /var/www/client-portal/app
git pull origin main
# run migrations if needed
# clear cache/restart services if needed
sudo systemctl reload nginx
sudo systemctl restart php8.3-fpm
13. Rollback Procedure
cd /var/www/client-portal/app
git log --oneline -n 5
git checkout <previous_stable_commit>
sudo systemctl restart php8.3-fpm
sudo systemctl reload nginx

14. Automated deploy from local machine

Run from local repository:

./scripts/deploy-c.sh racktables@client.colobix.net

Useful options:

./scripts/deploy-c.sh racktables@client.colobix.net --dry-run
./scripts/deploy-c.sh racktables@client.colobix.net --skip-migrate
./scripts/deploy-c.sh racktables@client.colobix.net --branch develop

Notes:

- Backup is created on remote host in /var/backups/client-portal
- The script runs git pull --ff-only on the remote checkout
- The script restarts only php8.3-fpm and reloads only nginx
- Remote user must be allowed to run sudo systemctl restart php8.3-fpm and sudo systemctl reload nginx
