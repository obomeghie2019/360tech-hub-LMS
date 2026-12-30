# 360 Attendance Station (DigitalPersona U.are.U 4500)

A small Windows app that runs on the PC the fingerprint reader is plugged into. It is used to
**enrol** learners' fingerprints and to take **attendance** (scan in / scan out). It talks to your website through
`api/attendance.php`, so attendance appears in **Admin → Attendance** straight away.

## What's new in 1.2 (staff sign-in, fingerprint reset)

- **Animated sign-in screen.** The station now opens with a sign-in page. Staff sign in with the same email and password they use on the LMS. Only **admin** and **instructor** accounts are accepted; learners are refused. Five wrong tries in a row lock that email for 15 minutes.
- **First time on a PC:** click **Server settings** on the sign-in page and enter the API address and key (Admin → Attendance → Scanner setup).
- **Offline:** if the internet is down, a staff member who has signed in on this PC before can still open the station (the PC keeps a salted hash, never the password). Fingerprint reset needs an online sign-in.
- **Log out** button in the top bar returns to the sign-in page, so a different staff member can take over. The signed-in name shows at the bottom left.
- **Reset fingerprints** (Enrol fingerprint tab, under the finger list):
  - *Clear ALL fingerprints of the selected learner* (the learner can enrol again).
  - *Clear only the finger chosen above.*
  - *Clear EVERY learner's fingerprints* (you must type RESET).
  **Only admin accounts can delete fingerprints.** Instructors can still enrol fingerprints, but the delete buttons are hidden for them on the station and on the website, and the website refuses the request too.
  Each reset is recorded on the website (table `fingerprint_audit`: who, which learner, how many).
- Website side: run **Upgrade database** once after uploading (schema 8 adds two small tables). `api/attendance.php` gets two new actions: `login` and `reset_fingerprint`.

## What's new in 1.1 (classic 3-D look, sign-in / sign-out control)
- **Classic 3-D theme**: bevelled buttons, sunken displays, green title bar.
- **Scan mode selector** at the top of the Attendance tab:
  - **SIGN IN** (green): every scan signs the learner in. If they had signed out, they are signed in again.
  - **SIGN OUT** (red): every scan signs the learner out. A learner who has not signed in today is refused.
  - **AUTO** (blue): the old behaviour. The first scan signs in and a later scan signs out.
  - A coloured banner over the scan card and a coloured result stamp (green IN / red OUT) always show which mode is on.
- **The register** on the right lists every approved learner with a coloured **IN / OUT / NOT YET** badge and the in and out times. Filter by All, In, Out or Not yet, or search. Counters at the top show how many are in, out and not yet in. It refreshes every 30 seconds, so sign-ins from other stations or the website appear too.
- **Admin control at will:** select a learner in the register and click **SIGN IN selected** or **SIGN OUT selected** (or double-click to flip them). No fingerprint is needed. These are recorded as *manual*. Set an **Admin PIN** in Settings to protect these buttons and the registration-number box (it stays unlocked for 5 minutes after a correct PIN).
- The registration-number box also follows the selected mode.
- Offline: scans and hand sign-ins made without internet are saved with their mode and sent later. The register updates at once on the screen.
- **Needs the matching website update** (`api/attendance.php` and `includes/bootstrap.php` in the new website zip). With the old website the app still works, but SIGN IN and SIGN OUT behave like AUTO.

## How it works
- Approved learners and their fingerprint templates are downloaded from the website.
- Each scan is matched on the PC with the DigitalPersona SDK (1:N identification, false-match rate 1 in 100,000).
- A match is sent to the website: the **first scan of the day signs in**, and a **later scan signs out** (after the cool-down set in Admin → Attendance → Scanner setup).
- **Offline-safe:** if the internet drops, scans are saved in `offline-queue.json` with their real time and sent automatically when the connection returns.
- The app won't let one finger be enrolled for two learners.
- If a learner has no fingerprint, they can sign in with their registration number.

## Requirements
- Windows 10/11 with .NET Framework 4.8 (already on Windows 10/11)
- A DigitalPersona / HID **U.are.U 4500** reader
- The **DigitalPersona U.are.U SDK for Windows** (it installs the reader driver/runtime and contains `DPUruNet.dll`)
- To build: Visual Studio 2019 or newer (".NET desktop development" workload), **or** the .NET SDK 6+

## Build
1. Install the U.are.U SDK and plug in the reader. If you see the reader in Device Manager, the driver works.
2. Copy `DPUruNet.dll` from the SDK (e.g. `C:\Program Files\DigitalPersona\U.are.U SDK\Windows\Lib\.NET\`) into `attendance-station\lib\`.
   The project targets **x64**. If you only have the 32-bit DLL, change `<PlatformTarget>` in `AttendanceStation.csproj` to `x86`.
3. Build:
   - Visual Studio: open `AttendanceStation.csproj` → Build → Release, **or**
   - Command line: `dotnet build -c Release`
4. Run `bin\Release\net48\360AttendanceStation.exe`. Copy that whole output folder to any other station PC; each one also needs the U.are.U runtime installed.

## First run
1. **Settings** tab: paste the **API URL** and **API key** from *Admin → Attendance → Scanner setup* on the website. Click **Test connection**, then **Save & restart reader**.
2. **Enrol fingerprint** tab: search for the learner (only *approved* registrations are listed), choose a finger, click **Start enrolment** and scan the same finger **4 times**.
3. **Attendance** tab: leave it open full-screen at the entrance.

## Troubleshooting
| Problem | Fix |
|---|---|
| "No fingerprint reader found" | Reinstall the U.are.U runtime/SDK, try another USB port, close other fingerprint software |
| `BadImageFormatException` on start | The platform doesn't match: use the x64 DPUruNet.dll with x64, or x86 with x86 |
| "Invalid API key" | Copy the key again from the website. Regenerating the key there invalidates the old one |
| Learner not in the Enrol list | Approve their registration in Admin → Learner Registrations, then click Refresh list |
| Frequent "not recognised" | Re-enrol with the finger pressed flat and centred. Enrol a second finger. Clean the glass |

Templates are stored as DigitalPersona FMD XML in the `learner_fingerprints` table. Fingerprint *images* are never stored or sent.
