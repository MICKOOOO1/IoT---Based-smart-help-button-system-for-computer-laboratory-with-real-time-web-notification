# Admin-only dashboard and MySQL setup

The dashboard and ticket-management actions require an administrator login. ESP32 devices can still submit help requests without a login; the public API does not allow them to view requests, acknowledge tickets, or resolve tickets.

## 1. Start XAMPP and create the database

Start **Apache** and **MySQL** in the XAMPP Control Panel. In a browser, open `http://localhost/phpmyadmin/`, select **Import**, and import `database/schema.sql`. This creates the `timbal_helpdesk` database and its `admins`, `requests` and `workstations` tables. The import is safe to repeat on an existing database: it only adds missing tables (`workstations` stores each PC's "Under repair" flag and its last LED signal).

The local XAMPP defaults are `127.0.0.1`, database `timbal_helpdesk`, MySQL user `root`, and an empty password. For a non-default MySQL setup, configure these environment variables for Apache/PHP: `TIMBAL_DB_HOST`, `TIMBAL_DB_NAME`, `TIMBAL_DB_USER`, and `TIMBAL_DB_PASS`. Do not deploy using an empty MySQL password.

## 2. Connect ESP32 help buttons

Set `API_URL` in `firmware/esp32_help_button.ino` to this computer's current Wi-Fi/LAN IPv4 address and keep `/Timbal/api.php` at the end. Your computer's current Wi-Fi address is `http://192.168.100.151/Timbal/api.php` (verify with `ipconfig` if your Wi-Fi network changes). The ESP32 and computer must be connected to the same network, and Windows Firewall must allow Apache on that network. Also set the lab Wi-Fi name and password and each button's `PC_NUMBER` to its global computer number from 1 to 125. On button press, the firmware sends a form POST with `computer_id`; the public API validates it, saves the request in MySQL's existing `requests` table, and the web dashboard's two-second polling displays it. The firmware prints the HTTP status and API response in Serial Monitor to help diagnose failed submissions.

Computer numbers map in groups of 25: 1–25 to `LAB-201`, 26–50 to `LAB-204`, 51–75 to `LAB-208`, 76–100 to `LAB-211`, and 101–125 to `LAB-216`. A successful device submission returns `success`, `message`, `led` and `computer_id` as JSON.

### Green and red LEDs

Wire a **green LED to D26** and a **red LED to D25**, each through a 220 Ω resistor to GND.

- **Green LED (3 seconds):** the request reached the admin desk (HTTP 200, `"led":"green"`).
- **Red LED (5 seconds):** the request did not get through. The server handles one button press at a time; if several students press at the same moment, the others get HTTP 429 with `"led":"red"` and `"retry_after":5`. The red LED also lights when Wi-Fi is down. The button ignores presses while the red LED is on; when it turns off, the student presses again.

### Online / offline PCs and labs

In **Computer labs**, select a lab and use **Set lab offline** / **Set all PCs online** to switch all 25 PCs at once, or click a PC and use **Turn PC online/offline** to change just that one. A button on an offline PC gets HTTP 423 with `"led":"red"` and its request is not saved. A lab shows ONLINE (all PCs on), `n/25 ONLINE` (some on) or OFFLINE (none on).

Collisions are recorded per PC, so the dashboard shows a blinking red LED on that PC (and a toast) for one minute.

## 3. Preserve existing help requests

From PowerShell, import the legacy JSON records into MySQL:

```powershell
& 'C:\xampp\php\php.exe' 'C:\xampp\htdocs\Timbal\database\import_legacy.php'
```

The import is safe to repeat: existing request IDs are skipped, and the JSON file is left unchanged as a backup.

## 4. Administrator account and login

On the same computer, open `http://localhost/Timbal/setup_admin.php`, choose a username and a password of at least 12 characters, and create the account.

If you ever need to reset the administrator password or create another admin from PowerShell CLI:

```powershell
& 'C:\xampp\php\php.exe' 'C:\xampp\htdocs\Timbal\reset_admin.php' admin AdminPass1234!
```

Use `http://localhost/Timbal/login.php` for future dashboard sign-ins. Use the **Log out** button in the dashboard to end the session.

## 5. Live testing and simulation

You can test without physical hardware at any time:
- Click the **⚡ Simulate request** button in the top bar to dispatch a live test request.
- The dashboard automatically updates metrics, triggers audio chimes (Web Audio API), sends browser notifications, and highlights the corresponding PC tile in red on the **Computer labs** telemetry panel.

## Access boundaries

- `index.php` and API request listing require an admin session.
- Acknowledge and resolve API actions require an admin session and a CSRF token.
- API `create` remains public for the ESP32 help buttons.
- MySQL stores salted password hashes using PHP's `password_hash`; raw passwords are never saved.

## Unresolved / Pending fix

`requests.status` has a fourth value, `pending_fix`, with the columns `pending_since`, `pending_reason` (`manual` or `carryover`) and `fix_notes`. Re-import `database/schema.sql` to upgrade an existing database; the `ALTER TABLE` lines at the end add them.

- **Needs fix** (admin button) moves an open or acknowledged request to the Pending fix list, with an optional note.
- **End-of-day carry-over:** every API call moves requests that are still open or acknowledged from an earlier day to `pending_fix` (reason `carryover`). The day boundary uses the lab time zone, `Asia/Manila` by default. Set the `TIMBAL_TIMEZONE` environment variable to change it.
- **Mark as fixed** resolves the request (its `resolved_at` appears in the Activity log) and clears the PC's *Under repair* flag if no other pending fix remains for that PC.