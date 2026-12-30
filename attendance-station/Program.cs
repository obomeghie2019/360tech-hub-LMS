using System;
using System.Diagnostics;
using System.Threading;
using System.Windows.Forms;

namespace AttendanceStation
{
    static class Program
    {
        static bool shown;

        [STAThread]
        static void Main()
        {
            try { System.IO.File.WriteAllText(System.IO.Path.Combine(AppDomain.CurrentDomain.BaseDirectory, "startup-trace.log"), "Attendance Station " + DateTime.Now + "\r\n"); } catch { }
            Log.Info("Main: " + Environment.OSVersion + ", CLR " + Environment.Version + ", " + (Environment.Is64BitProcess ? "x64" : "x86"));
            Application.EnableVisualStyles();
            Application.SetCompatibleTextRenderingDefault(false);
            Application.SetUnhandledExceptionMode(UnhandledExceptionMode.CatchException);
            Application.ThreadException += (s, e) =>
            {
                Log.Write("ThreadException", e.Exception);
                if (shown) return;            // one message is enough; the details are in error.log
                shown = true;
                MessageBox.Show(e.Exception.Message + "\n\nDetails were saved in error.log next to the program.", "Attendance Station", MessageBoxButtons.OK, MessageBoxIcon.Error);
                shown = false;
            };
            AppDomain.CurrentDomain.UnhandledException += (s, e) => Log.Write("UnhandledException", e.ExceptionObject as Exception ?? new Exception(e.ExceptionObject?.ToString()));
            StartWatchdog(Thread.CurrentThread);
            var cfg = StationSettings.Load();
            while (true)
            {
                var api = new ApiClient(cfg);
                Session who;
                Log.Info("showing the sign-in screen");
                using (var login = new LoginForm(cfg, api))
                {
                    if (login.ShowDialog() != DialogResult.OK) return;
                    who = login.Result;
                }
                api.StaffToken = who.Token;
                Log.Info("signed in as " + who.Email + " (" + who.Role + (who.Offline ? ", offline" : "") + "); creating MainForm");
                var form = new MainForm(cfg, api, who);
                Log.Info("MainForm created; running");
                Application.Run(form);
                if (!form.LoggedOut) break;    // closed with the X: quit. "Log out": back to the sign-in screen
            }
        }

        static long beat = Environment.TickCount;

        /// <summary>If the window stops responding, writes where the UI thread is stuck to startup-trace.log.</summary>
        static void StartWatchdog(Thread ui)
        {
            Application.Idle += (s, e) => beat = Environment.TickCount;
            var t = new System.Windows.Forms.Timer { Interval = 500 };
            t.Tick += (s, e) => beat = Environment.TickCount;
            t.Start();
            var w = new Thread(() =>
            {
                int dumps = 0;
                while (dumps < 3)
                {
                    Thread.Sleep(1000);
                    if (Environment.TickCount - beat < 5000) continue;
                    try
                    {
#pragma warning disable 618
                        ui.Suspend();
                        string st;
                        try { st = new StackTrace(ui, true).ToString(); } finally { ui.Resume(); }
#pragma warning restore 618
                        Log.Info("WINDOW NOT RESPONDING. The program is stuck here:\r\n" + st);
                    }
                    catch (Exception ex) { Log.Info("watchdog: " + ex.Message); }
                    dumps++;
                    Thread.Sleep(15000);
                }
            }) { IsBackground = true, Name = "watchdog" };
            w.Start();
        }
    }
}
