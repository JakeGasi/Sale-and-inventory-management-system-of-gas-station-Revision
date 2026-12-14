# SeaOil station operations

## Local branding assets

The PWA icons in `public/pwa` use the fuel-nozzle mark from `public/images/seaoil-system-logo.png`. Build the Vite assets for the local XAMPP installation.

## Install and test SeaOil locally

1. Build the assets with `npm ci` and `npm run build`. Start the app with `php artisan serve --host=127.0.0.1 --port=8000`. For Apache, use a virtual host whose document root is the Laravel `public` directory. The installable app uses the origin root for its launch URL and scope.
2. Open `http://127.0.0.1:8000/login` in Chrome or Edge. In DevTools under **Application**, inspect **Manifest** and **Service Workers**. Check that the manifest shows both icons and that `/service-worker.js` is activated.
3. Click **Install SeaOil** and accept the browser prompt. Launch the app from its shortcut and confirm that it opens in standalone mode. On iPhone or iPad, use Safari’s **Share → Add to Home Screen**, enable **Open as Web App** if offered, and tap **Add**. [Apple’s iPhone installation steps](https://support.apple.com/en-az/guide/iphone/iphea86e5236/26/ios/26)
4. On an already loaded page, toggle **Offline** in DevTools. Try a form in an isolated test copy and confirm that it shows a connection message. Navigate to a station page and verify that the offline notice replaces the page. Inspect **Cache Storage** to confirm that it contains the offline notice and icons. Restore connectivity and choose **Return to SeaOil**.
5. In a test database, open an authorized shift and complete a test POS sale. Repeated submissions with the same checkout key return the original receipt. Check the stock change and sales history against that receipt.

The service worker never queues or retries submissions. For a disconnect during checkout, check the receipt or sales history when the connection returns. A local station server can continue to operate while Internet access is down if staff can still reach that server.

## Future deployment from GitHub

Commit the application source, manifest, icon files, worker, and Docker configuration. The Docker build installs dependencies from the lockfiles, builds the Vite assets, and serves the Laravel `public` directory over Apache. Database credentials, application keys, writable storage, and build outputs belong outside the source repository.

- **Render** can build the included Dockerfile from the GitHub repository. Select the Docker runtime, leave the start command at the image default, and use `/up` as the health check. Apache uses Render’s `PORT` and defaults to `10000`. [Render web service port binding](https://render.com/docs/web-services#port-binding)
- **Clever Cloud** can build the same Dockerfile from the project root. Select the Docker runtime and run it with `PORT=8080`. Map the linked add-on’s `MYSQL_ADDON_HOST`, `MYSQL_ADDON_PORT`, `MYSQL_ADDON_DB`, `MYSQL_ADDON_USER`, and `MYSQL_ADDON_PASSWORD` to `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD`, respectively. Use `DB_CONNECTION=mysql`. If using these individual settings, clear any old `DB_URL` that points to a different database. [Clever Cloud Docker documentation](https://www.clever.cloud/developers/doc/deploy/applications/docker/) · [Clever Cloud MySQL variables](https://www.clever.cloud/developers/doc/manage/environment-variables/reference#mysql)

Set `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://<station-domain>`, `SESSION_SECURE_COOKIE=true`, `SESSION_DRIVER=database`, `CACHE_STORE=database`, `LOG_CHANNEL=stderr`, and the environment’s `APP_KEY` in the host settings. Supply `DB_CONNECTION=mysql` and `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD` from the selected MySQL service. Keep the existing key when moving encrypted data for the same installation.

Rehearse any database import and pending migrations separately against a staging database. The image build and startup leave migrations to the operator. After a future deploy, verify HTTPS responses for `/manifest.webmanifest`, `/service-worker.js`, `/pwa/icon-192.png`, `/pwa/icon-512.png`, and `/pwa/offline.html`. Check that the login form and Vite assets use HTTPS, then repeat the PWA browser checks. When changing precached icons or the offline page, increment the worker cache version to replace the prior files.

## XAMPP setup for the existing project

Start MySQL in the XAMPP Control Panel. From PowerShell, use the Laravel folder inside the workspace. Retain the existing `APP_KEY` and database credentials in `.env`. Confirm that `DB_CONNECTION=mysql`, `DB_HOST=127.0.0.1`, and `DB_DATABASE=Gas_station` point to the intended instance. Use the actual XAMPP port and database account. Remove any stale `DB_URL` when using discrete connection settings.

Put the station in a maintenance window and back up the database before applying the migration. Run these commands from the project folder.

```powershell
Set-Location 'C:\xampp\htdocs\Sales and Inventory for gas station\Gas_station'
$php = 'C:\xampp\php\php.exe'
& $php artisan optimize:clear
& $php artisan migrate:status
& $php artisan migrate
& $php artisan db:seed --class=RolePermissionSeeder
npm.cmd ci
npm.cmd run build
& $php artisan serve --host=127.0.0.1 --port=8000
```

Open `http://127.0.0.1:8000`. If dependencies and `public/build` are already present, skip the npm commands. Install PHP dependencies with `composer install` if `vendor` is missing. For a new installation only, copy `.env.example` to `.env`, set the database variables, and run `& $php artisan key:generate` before starting the app. For XAMPP Apache, configure the virtual host document root to point at the project's `public` folder and enable Laravel URL rewriting. Use `SESSION_DRIVER=database` and `CACHE_STORE=database` to support server-side sessions and checkout locks. Keep `APP_DEBUG=false` on an operational installation.

The upgrade copies existing stock balances into the new ledger at migration time. Earlier stock history and previously posted delivery quantities cannot be reconstructed reliably from the current schema. Existing sales, users, dips, and deliveries stay in place. Verify the balance and any open legacy shift before staff resume posting. Inspect triggers on any imported database before switching it into use. The inspected `Gas_station` schema had no triggers or views. A different legacy schema had a fuel stock trigger on a different table.

Use the role seeder above to apply the documented permission matrix to the five managed roles. The default DatabaseSeeder in `demo` and `testing` environments also seeds roles and permissions. For a new operational database, run `& $php artisan station:create-manager` from a trusted local console, then create individual accounts under Staff.

## XAMPP backup and restore rehearsal

Run a consistent dump while the app is in maintenance mode. Keep the SQL dump and `.env` backup in restricted storage. The SQL includes staff and transaction information. These commands assume the local administrative user is `root`. Enter its password at the prompt when configured.

```powershell
$mysql = 'C:\xampp\mysql\bin\mysql.exe'
$dump = 'C:\xampp\mysql\bin\mysqldump.exe'
$backup = 'C:\xampp\mysql\backup\Gas_station-before-upgrade.sql'
New-Item -ItemType Directory -Force (Split-Path $backup) | Out-Null
& $dump -u root -p --single-transaction --routines --events --triggers "--result-file=$backup" Gas_station
if ($LASTEXITCODE -ne 0) { throw 'Database backup failed.' }
& $mysql -u root -p -e 'CREATE DATABASE seaoil_restore_check CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
if ($LASTEXITCODE -ne 0) { throw 'Use a new restore-check database.' }
& $mysql -u root -p seaoil_restore_check -e "source $($backup.Replace('\','/'))"
if ($LASTEXITCODE -ne 0) { throw 'Database restore failed.' }
```

Point a separate Laravel instance at the restored database and compare table counts, recent receipts, tank balances, and shift closings before using the backup for recovery. Restore into a new database and switch configuration after verification. Take another backup before switching any live connection.

## Railway MySQL and local offline operation

Railway MySQL is the intended cloud main database. Provision MySQL alongside the hosted Laravel service and use same-project private networking. Set Laravel's `DB_CONNECTION=mysql`, and map the service references for `MYSQLHOST`, `MYSQLPORT`, `MYSQLDATABASE`, `MYSQLUSER`, and `MYSQLPASSWORD` to `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD`. Set `APP_KEY`, `APP_URL`, `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_DRIVER=database`, and `CACHE_STORE=database` in the service environment. Build the frontend before deployment, serve Laravel's `public` folder over HTTPS, and use `php artisan migrate --force` in the deployment environment. Rehearse importing a sanitized staging copy and verify SQL compatibility and balances before moving operational data. [Railway MySQL documentation](https://docs.railway.com/databases/mysql)

The local XAMPP instance can run all station screens over localhost or the station LAN with its own database and built assets. Local work during an outage requires a designated local database and staff access set up before the outage. Only one database should accept station transactions at a time. The application has no automatic synchronization or bidirectional merge.

Before switching to local operation, record the last confirmed cloud receipt and shift and freeze cloud writes. Use the most recent verified local copy. When the connection returns, freeze local writes, back up both databases, and reconcile the outage window by unique receipts, payments, posting references, shift numbers, and inventory ledger balances. If both databases accepted writes, keep both copies and reconcile each conflict under supervisor review before any import. Promote a full local copy only if it started from a verified common snapshot and cloud writes were frozen throughout. Resume cloud transactions once the reconciled totals, counts, deposit references, and audit history agree. If the previous POS created browser-local offline entries, preserve those entries and reconcile each against posted receipts before clearing browser data.

## Station rules to confirm

- One station-wide shift can be open at a time. A shift is assigned to the Manila date it opens, including when it ends after midnight. Sales and inventory reports use the Manila date of the individual posting. Database timestamps remain UTC internally.
- Cashiers open and close shifts, record POS payments, and enter bank deposit details after closing. Supervisor-approved signed cash movements affect the drawer. Deposits recorded after counting are tracked separately. Crew members enter dips and lubricant tallies and counts. Station Heads review discrepancies, approve deliveries, post stock adjustments, and void sales from the open shift. Immediate Managers also maintain staff, prices, tanks, and charts. Operators monitor reports, stock, variances, and audits. Crew assignments currently use station role access for active tanks and the open shift.
- Confirm the actual grades and tank assignments. The research lists three grades in the company profile and four in the inventory section. Confirm selling prices, reorder levels, the physical chart reference and units, the allowed method for combining readings, and whether interpolation and its stated rounding are acceptable. Each tank starts without an approved conversion until a manager confirms the chart in Inventory.
- Confirm the peso-sale conversion rule. The POS keeps the peso amount entered and rounds the implied fuel quantity to 0.01 L using half-up rounding. Liter sales calculate the amount from quantity and the captured unit price. The configurable promotion is one optional whole-sale percentage. Enable it after the station confirms the rule.
- Record both the declared invoice liters and the actual received liters. Approval posts the actual received liters, and the signed delivery variance equals received less declared liters. Reviewers provide a reason and verify the actual amount for older pending deliveries that lack it. Before and after unloading dip readings are optional reference records. Physical dip and count variances are recorded separately from inventory adjustments.
- Lubricant closing counts and tank closing dips should follow final sales and stock movements for the item. Use the variance review screen to document discrepancies and the Inventory adjustment action to post authorized stock corrections with the variance ID and reason in the reference.
- Verify actual receipt content, printer settings, cash handling, and bank reference policy during the station demo.

## Separate teacher-demo database

From a new PowerShell window, create an empty demo database. Stop if the database already exists and you are unsure of its contents. The commands below use a blank local root password, which is common in XAMPP development environments. Set the appropriate password privately for your installation. Keep the environment overrides in this demo shell only.

```powershell
Set-Location 'C:\xampp\htdocs\Sales and Inventory for gas station\Gas_station'
$php = 'C:\xampp\php\php.exe'
& C:\xampp\mysql\bin\mysql.exe -u root -e 'CREATE DATABASE seaoil_teacher_demo CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
if ($LASTEXITCODE -ne 0) { throw 'Create a fresh, separate demo database first.' }
$env:APP_ENV = 'demo'
$env:DB_CONNECTION = 'mysql'
$env:DB_HOST = '127.0.0.1'
$env:DB_PORT = '3306'
$env:DB_DATABASE = 'seaoil_teacher_demo'
$env:DB_USERNAME = 'root'
$env:DB_PASSWORD = ''
& $php artisan config:clear
& $php artisan migrate
if ($LASTEXITCODE -ne 0) { throw 'Demo migration failed.' }
& $php artisan db:seed --class=RolePermissionSeeder
if ($LASTEXITCODE -ne 0) { throw 'Role setup failed.' }
& $php artisan station:create-manager
& $php artisan serve --host=127.0.0.1 --port=8001
```

Open `http://127.0.0.1:8001` and sign in with the manager account you created. Add any staff accounts and inventory master records through the UI, then enter the demonstration transactions. Use Inventory to enter a clearly labeled chart for the demo before demonstrating dipping. The checklist assumes matching prices and starting stock. The integration tests create their own fixtures.

## Teacher-demo checklist

| Research problem or adviser recommendation | Screen and expected result | Verification |
| --- | --- | --- |
| Integrated POS and inventory | Open a shift, sell ₱100 fuel, sell one lubricant package, and print the receipt. Each sale changes stock once. A replay returns the same receipt, and an invalid sale rolls back all writes. | Automated checkout, replay, receipt rendering and rollback checks. Physical print pending. |
| Cash counting and two shifts | On Shifts, open with ₱100, take ₱100 cash and ₱20 GCash, approve a ₱10 cash-out, and count ₱189. Expected cash is ₱190 with a −₱1 variance. Non-cash totals appear separately. | Automated shift, cash movement, payment breakdown and variance checks. Bank deposit record rendering and persistence checked. Physical bank handoff pending. |
| Three-reading alternative and inaccurate fuel dipping | In Inventory, enter a clearly marked demo chart in the demo database. On Tank Readings, preview three millimeter readings, then save them. Compare expected liters with physical liters. | Automated tests for missing chart, preview, saved actor, signed variance, and unchanged expected stock. Official chart pending. |
| Delivery variance and one stock posting | On Deliveries, record 12 declared liters and 10 actual received liters. Review the −2 L variance, choose Post actual received liters, and confirm +10 L in Inventory. | Automated chartless entry, optional dip records, posting, and duplicate review checks. |
| Remaining fuel and low stock | In Dashboard, compare expected stock with the last dip. Set thresholds in Inventory and check both fuel and lubricant alerts. | Dashboard rendering and low-stock automated checks. |
| Lubricant shift reconciliation | On Lubricant Reconciliation, record a physical count for the exact product and package size. Crew or a supervisor can submit tally entries during the active shift, including a confirmed zero. Check the stock count and sales tally statuses independently. | Automated checks cover opening stock, receipts, adjustments, completed sales, late or missing tallies, and shift and package isolation. |
| Daily and yearly reports | In Reports, compare payment totals and opening + receipts − sales + voids + adjustments = closing. Print the summary. | Automated daily and yearly totals and ledger balance checks. Browser printing pending. |
| Role access and audit logs | Use separate accounts. Attempt a direct adjustment or POS request while signed in as crew. Use Audit Logs to inspect the actor and changes for authorized activity. | Automated direct-route denial, access change logging, sale reversal and audit screen rendering. Live role handoff pending. |
| XAMPP offline and Railway main database | Open the locally built app with WAN disconnected. Rehearse a backup restore and a Railway staging import with distinct test records. | Local build and populated-fixture MariaDB backup/restore verified. WAN and Railway staging rehearsals pending. |

