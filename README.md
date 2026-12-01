# Grimwald Atelier

*A Web-Based and Android Transaction Processing System for a European Theatrical Costume & Curio Rental House.*  
**Tagline:** `Curate. Lend. Return.`

---

## 1. Local Server Setup (XAMPP)

1. **Start XAMPP:** Start **Apache** (port `80`) and **MySQL** (`3306` default, or `3307` if customized in `my.ini`).
2. **Clone into XAMPP `htdocs`:**
   ```powershell
   cd C:\xampp\htdocs
   git clone https://github.com/Frosted0809/SoftDev-Project.git grimwald
   ```
3. **Create Local Config (Never Commit):**
   - Copy `api/config.local.example.php` → `api/config.local.php`.
   - Set `db.port` to match your XAMPP MySQL port (`3306` or `3307`).
   - Paste your Google AI Studio API key into `gemini.api_key` (model defaults to `gemini-3.5-flash-lite`; if omitted, Grimwald Assistant automatically uses deterministic SQL fallback).
4. **Import Database & Hash Seed Accounts:**
   - Import `database/grimwald_schema.sql`, then `database/grimwald_seed.sql` into `grimwald_db`.
   - Open `http://localhost/grimwald/database/generate_hashes.php` in your browser (`"success": true`).
   - Verify `http://localhost/grimwald/api/ping.php` and Web Admin at `http://localhost/grimwald/` (`admin` / `Admin@2026`).

### Optional: Retrain Phase 6 ML Model
`ml/model.json` is already pre-trained and committed so PHP scoring works out of the box. To regenerate and retrain:
```powershell
pip install scikit-learn
python ml/generate_seed_data.py
python ml/train.py
```

---

## 2. Running the Android App on a Physical Phone (No Emulator)

### First-Time Phone Preparation
1. On your Android phone, enable **Developer Options** (*Settings → About phone → tap Build number 7 times*).
2. Open **Developer Options** and enable **USB debugging**.
3. Open `C:\xampp\htdocs\grimwald\GrimwaldAtelier` in **Android Studio** and let Gradle sync.

---

### Option A — Via USB Type-C Cable (Recommended for Development)
Using `adb reverse` tunnels your phone's `127.0.0.1:80` directly to your PC's XAMPP Apache over the USB cable — no Wi-Fi IP changes, no Windows Firewall issues, and no hotspot isolation problems.

1. Connect your phone to your PC via **USB Type-C** and tap **Allow** on the *"Allow USB debugging?"* prompt.
2. In Android Studio's **Terminal** (or PowerShell using `%LOCALAPPDATA%\Android\Sdk\platform-tools\adb.exe`), run:
   ```powershell
   adb devices
   adb reverse tcp:80 tcp:80
   ```
3. Click **Run ▶** in Android Studio targeting your connected phone (or install via `.\gradlew.bat installDebug`).
4. On the **Staff Login** screen, confirm the server URL at the bottom is set to the default:
   ```text
   http://127.0.0.1/grimwald/api/
   ```
5. Log in with **`clara.b`** / **`Staff@2026`**.

> **Note:** If you unplug and replug your USB cable, re-run `adb reverse tcp:80 tcp:80`.

---

### Option B — Wirelessly Over Wi-Fi LAN (Great for Live Demos & Defense)
You do **not** need to edit Java code or rebuild the APK to switch from USB to Wi-Fi!

1. Connect both your **PC** and your **Android phone** to the **same Wi-Fi network** (or your phone's mobile hotspot — avoid public/campus Wi-Fi networks with client/AP isolation).
2. On your PC, find your local IPv4 address:
   ```powershell
   ipconfig
   ```
   Look for **IPv4 Address** under your active Wi-Fi adapter (e.g., `192.168.1.15`).
3. **Allow Apache Through Windows Firewall (one-time):**
   - Open *Windows Defender Firewall → Allow an app through firewall* → allow **Apache HTTP Server (`httpd.exe`)** on **Private** (and **Public** if using a hotspot), OR open inbound TCP port **80**.
   - Quick test: open `http://<YOUR-PC-IPV4>/grimwald/api/ping.php` in your phone's Chrome browser — you should see `{"success":true,"message":"Grimwald Atelier API is running."...}`.
4. *(Optional wireless deploy from Android Studio)*: Enable **Wireless debugging** under *Developer Options* on Android 11+, then in Android Studio click **Device Manager → Pair Devices Using Wi-Fi** to install without a cable.
5. Open **Grimwald Atelier** on your phone:
   - On the **Staff Login** screen, tap **`Server: http://127.0.0.1/grimwald/api/ (Tap to configure)`**.
   - Enter your PC's LAN API URL:
     ```text
     http://<YOUR-PC-IPV4>/grimwald/api/
     ```
     *(Example: `http://192.168.1.15/grimwald/api/`)*
   - Tap **Save** — this setting persists across logouts and app restarts. (Tap **Reset USB** anytime to switch back to `127.0.0.1`.)
6. Log in with **`clara.b`** / **`Staff@2026`**.
