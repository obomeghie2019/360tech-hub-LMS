using System;
using System.Collections.Generic;
using System.Drawing;
using System.Drawing.Drawing2D;
using System.Drawing.Text;
using System.Threading.Tasks;
using System.Windows.Forms;

namespace AttendanceStation
{
    /// <summary>
    /// The animated sign-in screen. Staff sign in with their LMS admin or instructor account.
    /// Every frame is drawn into a bitmap with plain GDI+ and shown in a PictureBox, so it looks the same on every PC.
    /// Only the two text boxes are real controls.
    /// </summary>
    public class LoginForm : Form
    {
        enum State { Idle, Busy, Success, Fail }

        readonly StationSettings cfg;
        readonly ApiClient api;
        public Session Result { get; private set; }

        readonly PictureBox canvas = new PictureBox { Dock = DockStyle.Fill, BackColor = Color.FromArgb(4, 40, 20) };
        readonly TextBox txtEmail = new TextBox { BorderStyle = BorderStyle.FixedSingle, Font = new Font("Segoe UI", 11f) };
        readonly TextBox txtPass = new TextBox { BorderStyle = BorderStyle.FixedSingle, Font = new Font("Segoe UI", 11f), UseSystemPasswordChar = true };
        readonly Timer frame = new Timer { Interval = 33 };
        readonly DateTime t0 = DateTime.Now;

        State state = State.Idle;
        DateTime stateAt = DateTime.Now;
        string message = "";
        bool showPass, hoverBtn, downBtn, hoverShow, hoverLink;
        Bitmap bmp;
        readonly Random rnd = new Random(7);
        readonly float[][] dots = new float[46][];    // x, y, speed, size, phase

        // layout (client coordinates)
        const int W = 780, H = 480;
        static readonly Rectangle Card = new Rectangle(420, 36, 332, 408);
        static readonly Rectangle BtnRect = new Rectangle(444, 330, 284, 46);
        static readonly Rectangle ShowRect = new Rectangle(684, 262, 44, 30);
        static readonly Rectangle LinkRect = new Rectangle(444, 392, 284, 24);

        public LoginForm(StationSettings settings, ApiClient client)
        {
            cfg = settings; api = client;
            try { Icon = Icon.ExtractAssociatedIcon(Application.ExecutablePath); } catch { }
            Text = "360 GLOBAL NETWORK LIMITED — Attendance Station sign-in";
            ClientSize = new Size(W, H);
            FormBorderStyle = FormBorderStyle.FixedSingle;
            MaximizeBox = false;
            StartPosition = FormStartPosition.CenterScreen;
            DoubleBuffered = true;
            KeyPreview = true;
            for (int i = 0; i < dots.Length; i++)
                dots[i] = new float[] { rnd.Next(W), rnd.Next(H), 6 + rnd.Next(26), 2 + rnd.Next(5), (float)(rnd.NextDouble() * 6.28) };

            Controls.Add(canvas);
            canvas.Controls.Add(txtEmail); canvas.Controls.Add(txtPass);
            txtEmail.Bounds = new Rectangle(444, 196, 284, 28);
            txtPass.Bounds = new Rectangle(444, 262, 234, 28);
            txtEmail.Text = cfg.LastEmail ?? "";
            txtEmail.TabIndex = 0; txtPass.TabIndex = 1;
            txtEmail.KeyDown += (s, e) => { if (e.KeyCode == Keys.Enter) { e.SuppressKeyPress = true; txtPass.Focus(); } };
            txtPass.KeyDown += async (s, e) => { if (e.KeyCode == Keys.Enter) { e.SuppressKeyPress = true; await DoLogin(); } };
            KeyDown += (s, e) => { if (e.KeyCode == Keys.Escape && state != State.Busy) { DialogResult = DialogResult.Cancel; } };

            canvas.MouseMove += (s, e) =>
            {
                bool b = BtnRect.Contains(e.Location), sh = ShowRect.Contains(e.Location), l = LinkRect.Contains(e.Location);
                hoverBtn = b; hoverShow = sh; hoverLink = l;
                canvas.Cursor = (b || sh || l) ? Cursors.Hand : Cursors.Default;
            };
            canvas.MouseLeave += (s, e) => { hoverBtn = hoverShow = hoverLink = false; downBtn = false; };
            canvas.MouseDown += (s, e) => { if (e.Button == MouseButtons.Left && BtnRect.Contains(e.Location)) downBtn = true; };
            canvas.MouseUp += async (s, e) =>
            {
                bool was = downBtn; downBtn = false;
                if (e.Button != MouseButtons.Left) return;
                if (was && BtnRect.Contains(e.Location)) await DoLogin();
                else if (ShowRect.Contains(e.Location)) { showPass = !showPass; txtPass.UseSystemPasswordChar = !showPass; }
                else if (LinkRect.Contains(e.Location) && state != State.Busy) ServerSettings();
            };

            frame.Tick += (s, e) => Render();
            Shown += (s, e) =>
            {
                frame.Start();
                if (string.IsNullOrEmpty(cfg.ApiKey)) message = "First time here? Click “Server settings” to enter the website address and key.";
                (string.IsNullOrEmpty(txtEmail.Text) ? txtEmail : txtPass).Focus();
            };
            FormClosed += (s, e) => { frame.Stop(); if (bmp != null) bmp.Dispose(); };
        }

        void SetState(State s) { state = s; stateAt = DateTime.Now; }
        double Since => (DateTime.Now - stateAt).TotalSeconds;

        async Task DoLogin()
        {
            if (state == State.Busy || state == State.Success) return;
            string email = txtEmail.Text.Trim(), pass = txtPass.Text;
            if (email == "" || pass == "") { Fail("Enter your email and password."); return; }
            if (string.IsNullOrEmpty(cfg.ApiKey) || string.IsNullOrEmpty(cfg.ApiUrl)) { Fail("Set the website address and key first (Server settings)."); return; }
            SetState(State.Busy); message = "";
            try
            {
                var s = await api.Login(email, pass);
                Result = s;
                message = s.Offline ? "Offline sign-in. Welcome back, " + s.Name + "." : "Welcome, " + s.Name + ".";
                SetState(State.Success);
                await Task.Delay(1150);
                DialogResult = DialogResult.OK;
            }
            catch (Exception ex) { Fail(ex.Message); }
        }

        void Fail(string msg) { message = msg; SetState(State.Fail); txtPass.SelectAll(); txtPass.Focus(); }

        void ServerSettings()
        {
            using (var f = new Form { Text = "Server settings", FormBorderStyle = FormBorderStyle.FixedDialog, StartPosition = FormStartPosition.CenterParent, ClientSize = new Size(470, 200), MaximizeBox = false, MinimizeBox = false, Font = new Font("Segoe UI", 9.5f) })
            {
                var l1 = new Label { Text = "Website API address (Admin → Attendance → Scanner setup)", Left = 14, Top = 12, Width = 440, Height = 20 };
                var u = new TextBox { Left = 14, Top = 34, Width = 440, Text = cfg.ApiUrl };
                var l2 = new Label { Text = "API key", Left = 14, Top = 70, Width = 200, Height = 20 };
                var k = new TextBox { Left = 14, Top = 92, Width = 440, Text = cfg.ApiKey, UseSystemPasswordChar = true };
                var ok = new Button { Text = "Save", Left = 270, Top = 148, Width = 90, Height = 32, DialogResult = DialogResult.OK };
                var cn = new Button { Text = "Cancel", Left = 366, Top = 148, Width = 90, Height = 32, DialogResult = DialogResult.Cancel };
                f.Controls.AddRange(new Control[] { l1, u, l2, k, ok, cn });
                f.AcceptButton = ok; f.CancelButton = cn;
                if (f.ShowDialog(this) == DialogResult.OK)
                {
                    cfg.ApiUrl = u.Text.Trim(); cfg.ApiKey = k.Text.Trim();
                    try { cfg.Save(); } catch { }
                    message = "Saved. You can sign in now.";
                }
            }
        }

        /* ================= drawing ================= */

        void Render()
        {
            try
            {
                var old = bmp;
                var nb = new Bitmap(W, H);
                using (var g = Graphics.FromImage(nb)) Draw(g, (DateTime.Now - t0).TotalSeconds);
                bmp = nb; canvas.Image = nb;
                if (old != null) old.Dispose();
                // keep the text boxes with the card while it shakes
                int dx = (int)ShakeX();
                txtEmail.Left = 444 + dx; txtPass.Left = 444 + dx;
            }
            catch (Exception ex) { Log.Write("LoginForm.Render", ex); }
        }

        double ShakeX() => state == State.Fail && Since < 0.5 ? Math.Sin(Since * 55) * 9 * (1 - Since / 0.5) : 0;

        static Font F(float size, FontStyle st = FontStyle.Regular) => new Font("Segoe UI", size, st, GraphicsUnit.Point);

        void Draw(Graphics g, double t)
        {
            g.SmoothingMode = SmoothingMode.AntiAlias;
            g.TextRenderingHint = TextRenderingHint.AntiAliasGridFit;
            g.PixelOffsetMode = PixelOffsetMode.HighQuality;

            // moving green background
            using (var br = new LinearGradientBrush(new Rectangle(0, 0, W, H), Color.FromArgb(3, 38, 18), Color.FromArgb(12, 120, 40), (float)(35 + 25 * Math.Sin(t * 0.25))))
                g.FillRectangle(br, 0, 0, W, H);
            using (var br = new SolidBrush(Color.FromArgb(40, 63, 211, 90)))
                g.FillEllipse(br, (float)(-120 + 40 * Math.Sin(t * 0.3)), (float)(260 + 30 * Math.Cos(t * 0.4)), 460, 460);

            // drifting dots
            foreach (var d in dots)
            {
                double y = (d[1] - t * d[2]) % H; if (y < 0) y += H;
                double x = d[0] + Math.Sin(t * 0.6 + d[4]) * 14;
                int a = (int)(30 + 70 * (0.5 + 0.5 * Math.Sin(t * 1.4 + d[4])));
                using (var br = new SolidBrush(Color.FromArgb(a, 160, 255, 180))) g.FillEllipse(br, (float)x, (float)y, d[3], d[3]);
            }

            DrawFingerprint(g, t);
            DrawCard(g, t);
        }

        void DrawFingerprint(Graphics g, double t)
        {
            float cx = 205, cy = 205;
            double sh = state == State.Fail && Since < 0.5 ? Math.Sin(Since * 55) * 7 * (1 - Since / 0.5) : 0;
            cx += (float)sh;
            bool ok = state == State.Success, bad = state == State.Fail && Since < 1.2, busy = state == State.Busy;
            Color baseC = ok ? Color.FromArgb(120, 255, 150) : bad ? Color.FromArgb(255, 110, 100) : Color.FromArgb(120, 235, 150);
            double speed = busy ? 3.2 : 1.5;
            float scanY = cy + (float)(Math.Sin(t * speed) * 118);
            if (ok) scanY = cy;

            // pulsing outer rings
            for (int k = 0; k < 3; k++)
            {
                double p = ((t * 0.55) + k / 3.0) % 1.0;
                float r = 128 + (float)(p * 40);
                using (var pen = new Pen(Color.FromArgb((int)(70 * (1 - p)), baseC), 2f)) g.DrawEllipse(pen, cx - r, cy - r * 1.18f, r * 2, r * 2 * 1.18f);
            }
            using (var pen = new Pen(Color.FromArgb(150, baseC), 2.5f)) g.DrawEllipse(pen, cx - 124, cy - 124 * 1.18f, 248, 248 * 1.18f);

            // ridges
            for (int i = 0; i < 13; i++)
            {
                float r = 14 + i * 8.6f;
                float top = cy - r * 1.18f;
                double dir = (i % 2 == 0) ? 1 : -1;
                float start = (float)(i * 23 + dir * t * (14 + i * 2.2) + (ok ? 0 : 0));
                float sweep = 190 + (i * 41) % 110;
                float near = Math.Max(0f, 1f - Math.Abs(top - scanY) / 46f);
                int a = Math.Min(255, (int)(85 + near * 170 + (ok ? 70 : 0)));
                using (var pen = new Pen(Color.FromArgb(a, baseC), 3f) { StartCap = LineCap.Round, EndCap = LineCap.Round })
                    g.DrawArc(pen, cx - r, cy - r * 1.18f, r * 2, r * 2 * 1.18f, start, sweep);
            }

            // scan beam, clipped to the print
            if (!ok)
            {
                var path = new GraphicsPath(); path.AddEllipse(cx - 124, cy - 124 * 1.18f, 248, 248 * 1.18f);
                var oldClip = g.Clip; g.SetClip(path);
                var beam = new Rectangle((int)cx - 130, (int)scanY - 14, 260, 28);
                using (var br = new LinearGradientBrush(beam, Color.FromArgb(0, baseC), Color.FromArgb(120, baseC), 90f))
                {
                    var blend = new ColorBlend(3) { Colors = new[] { Color.FromArgb(0, baseC), Color.FromArgb(170, baseC), Color.FromArgb(0, baseC) }, Positions = new[] { 0f, .5f, 1f } };
                    br.InterpolationColors = blend; g.FillRectangle(br, beam);
                }
                using (var pen = new Pen(Color.FromArgb(230, 255, 255, 255), 1.6f)) g.DrawLine(pen, cx - 124, scanY, cx + 124, scanY);
                g.Clip = oldClip; path.Dispose();
            }

            // success tick
            if (ok)
            {
                double p = Math.Min(1, Since / 0.55);
                var a = new PointF(cx - 46, cy + 4); var b = new PointF(cx - 14, cy + 38); var c = new PointF(cx + 52, cy - 36);
                using (var br = new SolidBrush(Color.FromArgb((int)(150 * p), 3, 40, 18))) g.FillEllipse(br, cx - 70, cy - 70, 140, 140);
                using (var pen = new Pen(Color.White, 9f) { StartCap = LineCap.Round, EndCap = LineCap.Round, LineJoin = LineJoin.Round })
                {
                    float p1 = (float)Math.Min(1, p * 2), p2 = (float)Math.Max(0, p * 2 - 1);
                    g.DrawLine(pen, a, new PointF(a.X + (b.X - a.X) * p1, a.Y + (b.Y - a.Y) * p1));
                    if (p2 > 0) g.DrawLine(pen, b, new PointF(b.X + (c.X - b.X) * p2, b.Y + (c.Y - b.Y) * p2));
                }
            }

            // titles
            using (var f1 = F(16, FontStyle.Bold)) using (var f2 = F(11.5f)) using (var f3 = F(9.5f))
            {
                var c = new StringFormat { Alignment = StringAlignment.Center };
                g.DrawString("360 GLOBAL NETWORK LIMITED", f1, Brushes.White, new RectangleF(cx - 230, 366, 460, 32), c);
                using (var br = new SolidBrush(Color.FromArgb(215, 235, 255, 225))) g.DrawString("Attendance Station", f2, br, new RectangleF(cx - 170, 400, 340, 24), c);
                using (var br = new SolidBrush(Color.FromArgb(150, 220, 245, 225))) g.DrawString("Fingerprint sign-in and sign-out for learners", f3, br, new RectangleF(cx - 170, 428, 340, 22), c);
            }
        }

        void DrawCard(Graphics g, double t)
        {
            int dx = (int)ShakeX();
            var card = new Rectangle(Card.X + dx, Card.Y, Card.Width, Card.Height);
            using (var path = Round(card, 18))
            {
                using (var sh = new SolidBrush(Color.FromArgb(60, 0, 0, 0))) g.FillPath(sh, Round(new Rectangle(card.X + 4, card.Y + 8, card.Width, card.Height), 18));
                using (var br = new SolidBrush(Color.FromArgb(244, 255, 255, 255))) g.FillPath(br, path);
                using (var pen = new Pen(Color.FromArgb(120, 255, 255, 255), 1.2f)) g.DrawPath(pen, path);
            }
            var green = Color.FromArgb(8, 134, 31);
            using (var br = new SolidBrush(green)) g.FillRectangle(br, card.X + 24, card.Y + 26, 34, 4);

            using (var ft = F(19, FontStyle.Bold)) using (var fs = F(9.5f)) using (var fl = F(9f, FontStyle.Bold))
            {
                g.DrawString("Staff sign-in", ft, Brushes.Black, card.X + 24, card.Y + 38);
                using (var br = new SolidBrush(Color.FromArgb(100, 110, 100))) g.DrawString("Use your LMS admin or instructor account.", fs, br, card.X + 24, card.Y + 78);
                using (var br = new SolidBrush(Color.FromArgb(70, 80, 70)))
                {
                    g.DrawString("EMAIL", fl, br, card.X + 24, 174);
                    g.DrawString("PASSWORD", fl, br, card.X + 24, 240);
                }
                // show / hide
                var sr = new Rectangle(ShowRect.X + dx, ShowRect.Y, ShowRect.Width, ShowRect.Height);
                using (var p = Round(sr, 6)) using (var br = new SolidBrush(hoverShow ? Color.FromArgb(222, 240, 226) : Color.FromArgb(238, 244, 240))) { g.FillPath(br, p); }
                using (var f = F(8.5f, FontStyle.Bold)) g.DrawString(showPass ? "Hide" : "Show", f, new SolidBrush(green), sr, new StringFormat { Alignment = StringAlignment.Center, LineAlignment = StringAlignment.Center });
            }

            // message
            if (!string.IsNullOrEmpty(message) && state != State.Busy)
            {
                Color c = state == State.Success ? green : state == State.Fail ? Color.FromArgb(190, 40, 30) : Color.FromArgb(80, 90, 80);
                using (var f = F(9.5f, FontStyle.Bold)) using (var br = new SolidBrush(c))
                    g.DrawString(message, f, br, new RectangleF(card.X + 24, 298, card.Width - 48, 32));
            }

            // button
            var b = new Rectangle(BtnRect.X + dx, BtnRect.Y, BtnRect.Width, BtnRect.Height);
            bool busy = state == State.Busy, done = state == State.Success;
            Color top = done ? Color.FromArgb(40, 170, 70) : Color.FromArgb(18, 155, 48), bot = Color.FromArgb(5, 98, 24);
            if (hoverBtn && !busy) { top = Color.FromArgb(40, 180, 70); }
            if (downBtn) b.Offset(0, 2);
            using (var p = Round(b, 10))
            {
                using (var sh = new SolidBrush(Color.FromArgb(50, 0, 60, 20))) g.FillPath(sh, Round(new Rectangle(b.X, b.Y + 3, b.Width, b.Height), 10));
                using (var br = new LinearGradientBrush(b, top, bot, 90f)) g.FillPath(br, p);
            }
            using (var f = F(12, FontStyle.Bold))
            {
                var c = new StringFormat { Alignment = StringAlignment.Center, LineAlignment = StringAlignment.Center };
                string label = done ? "Signed in" : busy ? "Checking" : "Sign in";
                g.DrawString(label, f, Brushes.White, new RectangleF(b.X, b.Y, b.Width - (busy ? 26 : 0), b.Height), c);
                if (busy)
                    for (int i = 0; i < 3; i++)
                    {
                        double ph = (t * 3 - i * 0.35) % 1.0;
                        float s = 5 + (float)(3 * Math.Max(0, Math.Sin(ph * Math.PI)));
                        using (var br = new SolidBrush(Color.White)) g.FillEllipse(br, b.Right - 70 + i * 12 - s / 2, b.Y + b.Height / 2f - s / 2, s, s);
                    }
            }

            // link
            using (var f = F(9.5f, hoverLink ? FontStyle.Underline : FontStyle.Regular))
                g.DrawString("Server settings", f, new SolidBrush(green), new RectangleF(LinkRect.X + dx, LinkRect.Y, LinkRect.Width, LinkRect.Height), new StringFormat { Alignment = StringAlignment.Center });
            using (var f = F(8f)) using (var br = new SolidBrush(Color.FromArgb(140, 140, 140)))
                g.DrawString("Version " + typeof(LoginForm).Assembly.GetName().Version.ToString(3), f, br, new RectangleF(card.X, card.Bottom - 26, card.Width, 18), new StringFormat { Alignment = StringAlignment.Center });
        }

        static GraphicsPath Round(Rectangle r, int rad)
        {
            var p = new GraphicsPath(); int d = rad * 2;
            p.AddArc(r.X, r.Y, d, d, 180, 90); p.AddArc(r.Right - d, r.Y, d, d, 270, 90);
            p.AddArc(r.Right - d, r.Bottom - d, d, d, 0, 90); p.AddArc(r.X, r.Bottom - d, d, d, 90, 90);
            p.CloseFigure(); return p;
        }
    }
}
