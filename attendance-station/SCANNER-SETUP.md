# 360 GLOBAL NETWORK LIMITED — Fingerprint Scanner Setup Guide
### DigitalPersona U.are.U 4500 + 360 Attendance Station

This guide takes you from "scanner plugged in" to "learners signing in and out with their fingerprint". Each attendance shows up on the website in **Admin → Attendance**.

---

## 0. What you already have ✅

| Prerequisite | Status |
|---|---|
| U.are.U 4500 scanner connected and recognised by Windows | ✅ Done |
| DigitalPersona **U.are.U RTE** installed | ✅ Done |
| `DPUruNet.dll` found at `C:\Program Files\DigitalPersona\U.are.U RTE\Windows\Lib\.NET\DPUruNet.dll` | ✅ Done |
| DLL architecture checked: **MSIL** (works with the project's x64 setting) | ✅ Done |

> ⚠️ **Do not touch** `C:\Program Files (x86)\HP Inc\WaecClient\DPUruNet.dll`. It belongs to the WAEC client. Moving or replacing it can break WAEC fingerprint capture.

### How the pieces fit

```
 ┌──────────────────────┐        HTTPS + API key        ┌──────────────────────────┐
 │  Entrance PC         │  ───────────────────────────► │  Your website            │
 │  U.are.U 4500 (USB)  │   learners, templates, clock  │  api/attendance.php      │
 │  360AttendanceStation│ ◄───────────────────────────  │  MySQL: attendance table │
 └──────────────────────┘                               └──────────────────────────┘
       matches fingers locally                           Admin → Attendance (reports)
```

---

## 1. Prepare the website (5 minutes)

Do this on your live site, or on your local XAMPP/WAMP copy if you're testing first.

1. **Upload the latest files** from `360techhub-website-lms.zip`. You don't need to upload the `attendance-station` folder to the web host.
2. **Existing installation only:** log in as admin and open `https://yourdomain.com/upgrade.php`, then click **Run upgrade**. This adds the registration, fingerprint and attendance tables and creates the API key.
3. **Check the tech skills:** go to **Admin → Tech Skills** and edit the amounts, durations and prerequisites.
4. **Approve learners:** go to **Admin → Learner Registrations** and click **Approve** for each admitted learner.
   > Only **approved** learners appear in the scanner app.
5. **Set the attendance rules** in **Admin → Attendance → Scanner setup**:
   - **Late after**: e.g. `09:15`
   - **Minutes before a second scan counts as sign-out**: e.g. `30`. A second scan within 30 minutes is ignored as "already signed in".
6. **Copy these two values** from the same page into Notepad:
   - **API URL**: e.g. `https://yourdomain.com/api/attendance.php`
   - **API key**: a long string of letters and numbers

> 💡 **Testing locally?** With XAMPP, the API URL looks like `http://localhost/360techhub/api/attendance.php`. You can switch to the live URL later in the app's Settings.

---

## 2. Put the DLL in the project

1. Unzip `360techhub-website-lms.zip` somewhere simple, e.g. `C:\360techhub\`.
2. **Copy** (don't move) the DLL:
   - From: `C:\Program Files\DigitalPersona\U.are.U RTE\Windows\Lib\.NET\DPUruNet.dll`
   - To: `C:\360techhub\attendance-station\lib\DPUruNet.dll`

   Or run this in PowerShell:
   ```powershell
   Copy-Item "C:\Program Files\DigitalPersona\U.are.U RTE\Windows\Lib\.NET\DPUruNet.dll" "C:\360techhub\attendance-station\lib\"
   ```
3. The folder should now look like this:
   ```
   C:\360techhub\attendance-station\
      AttendanceStation.csproj
      ApiClient.cs
      FingerprintReader.cs
      MainForm.cs
      Program.cs
      lib\
         DPUruNet.dll          ← new
   ```

---

## 3. Build the program

Choose **one** option.

### Option A — Visual Studio (recommended, point-and-click)

1. Download **Visual Studio Community** (free): <https://visualstudio.microsoft.com/vs/community/>
2. In the installer, tick **".NET desktop development"** and click Install. It's about 5–8 GB, so use a good connection.
3. Open Visual Studio → **Open a project or solution** → select `C:\360techhub\attendance-station\AttendanceStation.csproj`.
4. In the top toolbar, change **Debug** to **Release**.
5. Click **Build → Build Solution** (or press `Ctrl+Shift+B`).
6. Wait for **"Build succeeded"** at the bottom.

### Option B — Command line (smaller download, about 250 MB)

1. Open PowerShell **as Administrator** and install the .NET SDK:
   ```powershell
   winget install Microsoft.DotNet.SDK.8
   ```
   Close and reopen PowerShell afterwards.
2. Build:
   ```powershell
   cd C:\360techhub\attendance-station
   dotnet build -c Release
   ```
3. Look for **"Build succeeded"**. On the first run, it downloads the .NET Framework 4.8 reference files automatically.

### Where the program ends up

```
C:\360techhub\attendance-station\bin\Release\net48\360AttendanceStation.exe
```

Right-click it → **Send to → Desktop (create shortcut)**.

> ❗ **Build errors?** Copy the full error list (Visual Studio: the **Error List** panel; command line: the red lines) and send it to Claude. This is the first build against the real DigitalPersona library, so one or two small fixes may be needed.

---

## 4. First run and connection

1. Double-click **360AttendanceStation**. If Windows SmartScreen warns about an unknown app, click **More info → Run anyway**. It's your own build.
2. The status bar at the bottom should show **Reader: U.are.U 4500…**
   - If you see **"No fingerprint reader found"**, check section 9.
3. Open the **Settings** tab:
   - **API URL**: paste it from step 1.6
   - **API key**: paste it from step 1.6
   - **Fingerprint reader**: leave it on the U.are.U 4500
4. Click **Test connection**. It should say **"Connected to 360 GLOBAL NETWORK LIMITED"** in green.
5. Click **Save & restart reader**.

The settings are saved in `settings.json` next to the `.exe`, so you only do this once.

---

## 5. Enrol learners' fingerprints

Do this once per learner, e.g. on resumption day, with the printed registration slip in hand.

1. Open the **Enrol fingerprint** tab.
2. Type the learner's **registration number** (e.g. `360TH/2026/0001`) or name in the search box and click them in the list.
   - A **✓** after a name means they already have a fingerprint.
   - Can't find someone? Approve them on the website, then click **Refresh list**.
3. Choose the **Finger**. Use **Right index** as the standard.
4. Click **Start enrolment**.
5. The learner places the finger **flat in the centre** of the glass, lifts it, and repeats. **4 good scans** are needed, and the progress bar fills as you go.
6. You'll see **"✓ Right index enrolled for …"**. Done.
7. Tick **Fingerprint enrolled: ☐ Yes** in the office-use box on their slip.

**Good practice**
- Enrol a **second finger** (e.g. Left index) for everyone. Cuts, burns, dry skin or dirt can make one finger fail.
- Wipe the scanner glass with a soft dry cloth before each enrolment session.
- Very dry fingers scan poorly. Ask the learner to rub their fingertip on their forehead or palm first.
- The app **blocks** enrolling a finger that already belongs to another learner. If this happens, someone is using the wrong account.

You can check progress on the website: **Admin → Learner Registrations** shows **Enrolled / No** for each learner, and **Admin → Attendance** shows how many learners are **without fingerprint**.

---

## 6. Daily attendance

1. Open the **Attendance** tab and leave the app running, maximised, at the entrance.
2. **Arriving:** the learner scans → green **"Signed in · 8:42 AM"** (or **"(late)"** after the late time).
3. **Leaving:** the learner scans again (after the cool-down, e.g. 30 minutes) → orange **"Signed out · 4:05 PM"**.
4. **Scanning twice by mistake:** a grey **"Already signed in at 8:42 AM"**. Nothing changes.
5. **Not recognised:** a red message. The learner should try again with the same finger pressed flat, or use the fallback below.
6. **Fallback for no fingerprint or an injured finger:** type the **registration number** in the box at the bottom right and click **Sign in / out**.

**On the website**
- **Admin → Attendance → Daily register:** present, absent, late, time in and out. You can also **Mark in / Sign out / Clear** manually, e.g. if the PC was off.
- **Admin → Attendance → Reports:** any date range, attendance %, late days, and CSV export.
- **Admin → Attendance → Live screen:** a full-screen display for a TV or monitor at reception. It updates within a few seconds of each scan.

### No internet? No problem
If the connection drops, scans are still accepted and saved on the PC (`offline-queue.json`) **with their real time**. The status bar shows **"Offline queue: N"**. When the internet returns, the app sends them automatically, at the latest during its 5-minute sync, and the website records the original scan times.

> The app matches fingerprints **on the PC**, so recognition keeps working offline for anyone enrolled before the connection dropped.

---

## 7. Start automatically when the PC boots

1. Press **Windows + R**, type `shell:startup`, and press Enter.
2. Copy your **360AttendanceStation** shortcut into the folder that opens.
3. Optional extras for an entrance kiosk:
   - **Settings → System → Power** → set **Screen** and **Sleep** to **Never**.
   - **Settings → Accounts → Sign-in options**: consider automatic sign-in for a dedicated attendance PC.
   - Plug the scanner straight into the PC, not through a USB hub, and keep the cable away from where people walk.

---

## 8. Adding another station PC (optional)

For a second entrance or a second hall:
1. On the new PC, install the **U.are.U RTE / driver** (the same installer you used) and plug in a scanner.
2. Copy the whole folder `bin\Release\net48\` from the first PC. You don't need to build again.
3. Run `360AttendanceStation.exe` → **Settings** → enter the same API URL and key.

All stations share the same learners and fingerprints, because templates are stored on the website.

---

## 9. Troubleshooting

| Problem | What to do |
|---|---|
| **"No fingerprint reader found"** | Unplug and replug the scanner, then click **Save & restart reader** in Settings. Try another USB port. Check **Device Manager → Biometric devices** for errors. Close any other program using the scanner (e.g. WAEC client, HP software) |
| **`BadImageFormatException`** or **"Unable to load DLL dpfpdd.dll"** at start-up | Mismatch between 32-bit and 64-bit. Open `AttendanceStation.csproj` in Notepad, change `<PlatformTarget>x64</PlatformTarget>` to `x86`, save, then build again |
| **"Invalid API key"** | Copy the key again from **Admin → Attendance → Scanner setup**. If someone clicked **Regenerate**, the old key stopped working |
| **"Unexpected server reply"** | The API URL is wrong. It must end in `/api/attendance.php`. Open it in a browser: `{"ok":false,"message":"Invalid API key."}` means the URL is correct |
| **"Cannot reach the website"** | Check the internet. Scans are queued offline in the meantime |
| **Learner missing from the Enrol list** | Approve their registration on the website, then click **Refresh list** |
| **"Registration is not active"** when scanning | Their status changed (rejected or graduated). Set it back to **Approved** if needed |
| **Often "not recognised"** | Clean the glass, re-enrol pressing flat and centred, and enrol a second finger |
| **Wrong times on the website** | Set the hosting server's time zone: `define('APP_TIMEZONE', 'Africa/Lagos');` in `config.php`. Also check the PC clock |
| **SmartScreen blocks the .exe** | **More info → Run anyway**, or right-click the .exe → Properties → tick **Unblock** |

---

## 10. Security and privacy

- **Use HTTPS** for the API URL on the live site (free SSL in cPanel → *SSL/TLS Status* / AutoSSL). The API key travels with every request.
- **Treat the API key like a password.** If a station PC is lost or someone leaves, go to **Scanner setup → Regenerate key** and update the remaining stations.
- **No fingerprint images are stored or sent.** Only the DigitalPersona template (FMD) is saved in the `learner_fingerprints` table, and an image can't be rebuilt from it.
- The registration form's declaration covers consent to fingerprint capture. Keep the printed slip.
- To **remove a learner's fingerprint**, go to **Admin → Learner Registrations → open learner → Fingerprints → 🗑**. Deleting a registration deletes its fingerprints and attendance too.

---

## 11. Go-live checklist

- [ ] Website upgraded (`upgrade.php`) and tech skills set
- [ ] Learners approved in **Admin → Learner Registrations**
- [ ] Late time and cool-down set in **Scanner setup**
- [ ] `DPUruNet.dll` copied to `attendance-station\lib\`
- [ ] Program built: **"Build succeeded"**
- [ ] Settings → **Test connection** shows **"Connected to 360 GLOBAL NETWORK LIMITED"**
- [ ] Test learner enrolled (4 scans) → shows **Enrolled** on the website
- [ ] Test scan → **Signed in** appears in **Admin → Attendance**
- [ ] Second scan after the cool-down → **Signed out**
- [ ] Internet unplugged → scan → **"Recorded offline"** → reconnect → record appears on the website
- [ ] Shortcut placed in `shell:startup`
- [ ] All learners enrolled, two fingers each

---

*360 GLOBAL NETWORK LIMITED*
