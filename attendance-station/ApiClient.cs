using System;
using System.Collections.Generic;
using System.IO;
using System.Linq;
using System.Net;
using System.Net.Http;
using System.Text;
using System.Threading.Tasks;
using System.Web.Script.Serialization;

namespace AttendanceStation
{
    /// <summary>Station settings, saved as settings.json next to the .exe.</summary>
    public class StationSettings
    {
        public string ApiUrl { get; set; } = "https://yourdomain.com/api/attendance.php";
        public string ApiKey { get; set; } = "";
        public int ReaderIndex { get; set; } = 0;
        /// <summary>If set, signing a learner in or out by hand (roster buttons) asks for this PIN. Leave empty for no PIN.</summary>
        public string AdminPin { get; set; } = "";
        /// <summary>The last account that signed in on this PC (filled in on the login screen).</summary>
        public string LastEmail { get; set; } = "";
        /// <summary>A salted hash (never the password itself) so the same staff member can still open the station when the internet is down.</summary>
        public string OfflineSalt { get; set; } = "";
        public string OfflineHash { get; set; } = "";
        public string OfflineName { get; set; } = "";
        public string OfflineRole { get; set; } = "";

        static string FilePath => Path.Combine(AppDomain.CurrentDomain.BaseDirectory, "settings.json");

        public static StationSettings Load()
        {
            try
            {
                if (File.Exists(FilePath))
                    return new JavaScriptSerializer().Deserialize<StationSettings>(File.ReadAllText(FilePath)) ?? new StationSettings();
            }
            catch { }
            return new StationSettings();
        }

        public void Save() => File.WriteAllText(FilePath, new JavaScriptSerializer().Serialize(this));
    }

    public class Learner
    {
        public int id { get; set; }
        public string reg_no { get; set; }
        public string name { get; set; }
        public string skill { get; set; }
        public string fingers { get; set; }
        public string state { get; set; }      // in | out | none (today)
        public string time_in { get; set; }
        public string time_out { get; set; }
        public override string ToString() => $"{reg_no}  —  {name}" + (string.IsNullOrEmpty(fingers) ? "" : "   ✓");
    }

    public class Template
    {
        public int id { get; set; }
        public int registration_id { get; set; }
        public string finger { get; set; }
        public string fmd { get; set; }
    }

    public class ClockResult
    {
        public bool ok { get; set; }
        public string action { get; set; }   // in | out | already
        public string message { get; set; }
        public string name { get; set; }
        public string reg_no { get; set; }
        public string skill { get; set; }
        public string passport { get; set; }
        public string time { get; set; }
        public bool late { get; set; }
    }

    /// <summary>The staff member who is signed in to the station.</summary>
    public class Session
    {
        public string Name { get; set; }
        public string Email { get; set; }
        public string Role { get; set; }
        public string Token { get; set; }
        public bool Offline { get; set; }
        public bool IsAdmin => Role == "admin";
    }

    public class LoginResult
    {
        public bool ok { get; set; }
        public string message { get; set; }
        public string name { get; set; }
        public string email { get; set; }
        public string role { get; set; }
        public string token { get; set; }
    }

    public class ResetResult
    {
        public bool ok { get; set; }
        public int removed { get; set; }
        public string message { get; set; }
    }

    class ApiResponse<T>
    {
        public bool ok { get; set; }
        public string message { get; set; }
        public List<Learner> learners { get; set; }
        public List<Template> templates { get; set; }
    }

    class QueuedScan
    {
        public int registration_id { get; set; }
        public long scanned_at { get; set; }
        public string mode { get; set; }       // in | out | null (automatic)
        public string method { get; set; }     // manual | null
    }

    /// <summary>Talks to the website's api/attendance.php.</summary>
    public class ApiClient
    {
        readonly HttpClient http;
        readonly StationSettings cfg;
        readonly JavaScriptSerializer json = new JavaScriptSerializer { MaxJsonLength = int.MaxValue };
        static string QueuePath => Path.Combine(AppDomain.CurrentDomain.BaseDirectory, "offline-queue.json");
        static readonly object queueLock = new object();

        public ApiClient(StationSettings settings)
        {
            ServicePointManager.SecurityProtocol |= SecurityProtocolType.Tls12;
            cfg = settings;
            http = new HttpClient { Timeout = TimeSpan.FromSeconds(20) };
        }

        /// <summary>Token of the signed-in staff member; sent with staff-only actions (fingerprint reset).</summary>
        public string StaffToken { get; set; }

        HttpRequestMessage Req(HttpMethod m, string action, object body = null)
        {
            var sep = cfg.ApiUrl.Contains("?") ? "&" : "?";
            var r = new HttpRequestMessage(m, cfg.ApiUrl + sep + "action=" + action);
            r.Headers.Add("X-Api-Key", cfg.ApiKey);
            if (!string.IsNullOrEmpty(StaffToken)) r.Headers.Add("X-Staff-Token", StaffToken);
            if (body != null) r.Content = new StringContent(json.Serialize(body), Encoding.UTF8, "application/json");
            return r;
        }

        async Task<string> Send(HttpMethod m, string action, object body = null)
        {
            using (var res = await http.SendAsync(Req(m, action, body)).ConfigureAwait(false))
            {
                var text = await res.Content.ReadAsStringAsync().ConfigureAwait(false);
                if (res.StatusCode == HttpStatusCode.Unauthorized)
                {
                    if (text.Contains("sign-in has expired")) throw new Exception("Your sign-in has expired. Please log out and sign in again.");
                    throw new Exception("Invalid API key — check the server settings.");
                }
                if (!text.TrimStart().StartsWith("{")) throw new Exception("Unexpected server reply (" + (int)res.StatusCode + "). Check the API URL.");
                return text;
            }
        }

        public async Task<string> Ping()
        {
            var d = json.Deserialize<Dictionary<string, object>>(await Send(HttpMethod.Get, "ping"));
            return d.ContainsKey("site") ? d["site"].ToString() : "OK";
        }

        /// <summary>Checks an LMS admin or instructor account. Falls back to the saved offline hash only when the server cannot be reached.</summary>
        public async Task<Session> Login(string email, string password)
        {
            email = (email ?? "").Trim().ToLowerInvariant();
            LoginResult r;
            try
            {
                r = json.Deserialize<LoginResult>(await Send(HttpMethod.Post, "login", new { email, password }));
            }
            catch (Exception ex) when (ex is HttpRequestException || ex is TaskCanceledException || ex is WebException)
            {
                var off = OfflineLogin(email, password);
                if (off != null) return off;
                throw new Exception("Cannot reach the website, and this account has not signed in on this PC before. Check the internet and the server settings.");
            }
            if (!r.ok) throw new InvalidOperationException(r.message ?? "Sign-in failed.");
            cfg.LastEmail = email; cfg.OfflineName = r.name; cfg.OfflineRole = r.role;
            cfg.OfflineSalt = Convert.ToBase64String(Guid.NewGuid().ToByteArray());
            cfg.OfflineHash = Hash(email, password, cfg.OfflineSalt);
            try { cfg.Save(); } catch { }
            return new Session { Name = r.name, Email = r.email, Role = r.role, Token = r.token };
        }

        Session OfflineLogin(string email, string password)
        {
            if (string.IsNullOrEmpty(cfg.OfflineHash) || cfg.LastEmail != email) return null;
            if (Hash(email, password, cfg.OfflineSalt) != cfg.OfflineHash) throw new InvalidOperationException("Incorrect email or password.");
            return new Session { Name = cfg.OfflineName, Email = email, Role = cfg.OfflineRole, Offline = true };
        }

        static string Hash(string email, string password, string salt)
        {
            using (var kdf = new System.Security.Cryptography.Rfc2898DeriveBytes(email + "|" + password, Convert.FromBase64String(salt), 20000))
                return Convert.ToBase64String(kdf.GetBytes(24));
        }

        /// <summary>Removes one finger (or every finger when <paramref name="finger"/> is empty) of a learner. Needs a signed-in staff token.</summary>
        public async Task<ResetResult> ResetFingerprint(int registrationId, string finger = null)
        {
            var body = new Dictionary<string, object> { { "registration_id", registrationId } };
            if (!string.IsNullOrEmpty(finger)) body["finger"] = finger;
            var r = json.Deserialize<ResetResult>(await Send(HttpMethod.Post, "reset_fingerprint", body));
            if (!r.ok) throw new Exception(r.message);
            return r;
        }

        /// <summary>Removes every fingerprint of every learner (admin accounts only).</summary>
        public async Task<ResetResult> ResetAllFingerprints()
        {
            var r = json.Deserialize<ResetResult>(await Send(HttpMethod.Post, "reset_fingerprint", new { scope = "all" }));
            if (!r.ok) throw new Exception(r.message);
            return r;
        }

        public async Task<List<Learner>> GetLearners()
        {
            var r = json.Deserialize<ApiResponse<Learner>>(await Send(HttpMethod.Get, "learners"));
            if (!r.ok) throw new Exception(r.message);
            return r.learners ?? new List<Learner>();
        }

        public async Task<List<Template>> GetTemplates()
        {
            var r = json.Deserialize<ApiResponse<Template>>(await Send(HttpMethod.Get, "templates"));
            if (!r.ok) throw new Exception(r.message);
            return r.templates ?? new List<Template>();
        }

        public async Task Enroll(int registrationId, string finger, string fmdXml)
        {
            var r = json.Deserialize<Dictionary<string, object>>(await Send(HttpMethod.Post, "enroll", new { registration_id = registrationId, finger, fmd = fmdXml }));
            if (!(r.ContainsKey("ok") && (bool)r["ok"])) throw new Exception(r.ContainsKey("message") ? r["message"].ToString() : "Enrolment failed.");
        }

        /// <param name="mode">"in", "out", or null for automatic (first scan in, later scan out)</param>
        /// <param name="manual">true when staff signed the learner in or out by hand</param>
        public async Task<ClockResult> Clock(int registrationId, long? scannedAt = null, string mode = null, bool manual = false)
        {
            var body = new Dictionary<string, object> { { "registration_id", registrationId } };
            if (scannedAt.HasValue) body["scanned_at"] = scannedAt.Value;
            if (mode == "in" || mode == "out") body["mode"] = mode;
            if (manual) body["method"] = "manual";
            return json.Deserialize<ClockResult>(await Send(HttpMethod.Post, "clock", body));
        }

        public async Task<ClockResult> ClockByRegNo(string regNo, string mode = null)
        {
            var body = new Dictionary<string, object> { { "reg_no", regNo } };
            if (mode == "in" || mode == "out") body["mode"] = mode;
            return json.Deserialize<ClockResult>(await Send(HttpMethod.Post, "clock_regno", body));
        }

        /// <summary>Absolute URL for a site-relative path such as /uploads/passports/x.jpg.</summary>
        public string Absolute(string path)
        {
            if (string.IsNullOrEmpty(path)) return null;
            try { return new Uri(new Uri(cfg.ApiUrl), path).ToString(); } catch { return null; }
        }

        public async Task<byte[]> Download(string url)
        {
            try { return await http.GetByteArrayAsync(url).ConfigureAwait(false); } catch { return null; }
        }

        /* ---------- Offline queue: scans made while the internet is down ---------- */
        public void Queue(int registrationId, string mode = null, bool manual = false)
        {
            lock (queueLock)
            {
                var list = LoadQueue();
                list.Add(new QueuedScan { registration_id = registrationId, scanned_at = DateTimeOffset.UtcNow.ToUnixTimeSeconds(), mode = mode, method = manual ? "manual" : null });
                File.WriteAllText(QueuePath, json.Serialize(list));
            }
        }

        public int QueueCount { get { lock (queueLock) return LoadQueue().Count; } }

        List<QueuedScan> LoadQueue()
        {
            try { return File.Exists(QueuePath) ? json.Deserialize<List<QueuedScan>>(File.ReadAllText(QueuePath)) ?? new List<QueuedScan>() : new List<QueuedScan>(); }
            catch { return new List<QueuedScan>(); }
        }

        /// <summary>Sends queued scans in order; stops at the first network failure.</summary>
        public async Task<int> FlushQueue()
        {
            List<QueuedScan> list;
            lock (queueLock) list = LoadQueue();
            int sent = 0;
            foreach (var s in list.OrderBy(x => x.scanned_at).ToList())
            {
                try { await Clock(s.registration_id, s.scanned_at, s.mode, s.method == "manual"); }
                catch (HttpRequestException) { break; }
                catch (TaskCanceledException) { break; }
                sent++;
            }
            if (sent > 0)
                lock (queueLock)
                {
                    var rest = LoadQueue().OrderBy(x => x.scanned_at).Skip(sent).ToList();
                    File.WriteAllText(QueuePath, json.Serialize(rest));
                }
            return sent;
        }
    }
}
