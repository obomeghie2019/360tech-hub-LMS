using System;
using System.Collections.Generic;
using System.Drawing;
using System.IO;
using System.Linq;
using System.Net.Http;
using System.Threading.Tasks;
using System.Windows.Forms;
using DPUruNet;

namespace AttendanceStation
{
    public class MainForm : Form
    {
        enum Mode { Idle, Attendance, Enrol }
        /// <summary>What a fingerprint scan (or the registration-number box) does.</summary>
        enum ScanMode { Auto, SignIn, SignOut }

        readonly StationSettings cfg;
        ApiClient api;
        readonly Session me;
        /// <summary>True when the staff member clicked Log out (the program then shows the sign-in screen again).</summary>
        public bool LoggedOut;
        ToolStripStatusLabel stUser; Button3D btnClearLearner, btnClearFinger, btnClearAll;
        FingerprintReader reader;
        Mode mode = Mode.Idle;
        ScanMode scanMode = ScanMode.Auto;
        DateTime adminUntil = DateTime.MinValue;

        // Local gallery for 1:N matching
        readonly List<Fmd> gallery = new List<Fmd>();
        readonly List<int> galleryOwner = new List<int>();
        Dictionary<int, Learner> learners = new Dictionary<int, Learner>();
        int lastRid = -1; DateTime lastRidAt = DateTime.MinValue;

        // Enrolment state
        Learner enrolLearner;
        readonly List<Fmd> enrolScans = new List<Fmd>();

        // UI
        TabControl tabs; Title3D title;
        Button3D btnIn, btnOut, btnAuto;
        Lcd3D lcdIn, lcdOut, lcdNone;
        Label lblBanner, lblName, lblInfo, lblResult, lblPrompt, lblSelected;
        PictureBox photo;
        ListView lvRoster; string rosterFilter = "all"; Button3D[] filterBtns; TextBox txtRosterSearch;
        Button3D btnSelIn, btnSelOut; TextBox txtRegNo;
        TextBox txtSearch; ListBox lstLearners; ComboBox cboFinger; Button3D btnStartEnrol, btnCancelEnrol; Label lblEnrol; ProgressBar prgEnrol;
        TextBox txtUrl, txtKey, txtPin; ComboBox cboReader; Label lblTest;
        ToolStripStatusLabel stReader, stTemplates, stQueue, stNet;
        Timer clockTimer, syncTimer, rosterTimer, resetTimer;

        public MainForm(StationSettings settings, ApiClient client, Session session)
        {
            cfg = settings; api = client; me = session;
            try { Icon = Icon.ExtractAssociatedIcon(Application.ExecutablePath); } catch { }
            Text = "360 GLOBAL NETWORK LIMITED — Attendance Station  |  " + me.Name;
            Size = new Size(1180, 780);
            MinimumSize = new Size(1000, 660);
            StartPosition = FormStartPosition.CenterScreen;
            Font = T.F(9.5f);
            BackColor = T.Face;
            Log.Info("BuildUi...");
            BuildUi();
            Log.Info("BuildUi done; ApiClient...");
            Log.Info("ctor done");
            Shown += (s, e) => { Log.Info("Shown"); BeginInvoke(new Action(async () => { try { await StartUp(); } catch (Exception ex) { Log.Write("StartUp", ex); MessageBox.Show(this, ex.Message, "Start-up", MessageBoxButtons.OK, MessageBoxIcon.Warning); } })); };
            FormClosing += (s, e) => reader?.Dispose();
        }

        /* ================= UI ================= */
        void BuildUi()
        {
            tabs = new TabControl { Dock = DockStyle.Fill, Padding = new Point(18, 6), Font = T.F(10f, true) };
            tabs.TabPages.Add(BuildAttendanceTab());
            tabs.TabPages.Add(BuildEnrolTab());
            tabs.TabPages.Add(BuildSettingsTab());
            tabs.SelectedIndexChanged += (s, e) => { if (tabs.SelectedIndex == 0) { CancelEnrol(); mode = Mode.Attendance; } else if (tabs.SelectedIndex == 2) { CancelEnrol(); mode = Mode.Idle; } else if (enrolLearner == null) mode = Mode.Idle; };

            var status = new StatusStrip { BackColor = T.Face };
            stReader = new ToolStripStatusLabel("Reader: —") { BorderSides = ToolStripStatusLabelBorderSides.All, BorderStyle = Border3DStyle.SunkenInner };
            stTemplates = new ToolStripStatusLabel("Fingerprints: 0") { BorderSides = ToolStripStatusLabelBorderSides.All, BorderStyle = Border3DStyle.SunkenInner };
            stQueue = new ToolStripStatusLabel("Offline queue: 0") { BorderSides = ToolStripStatusLabelBorderSides.All, BorderStyle = Border3DStyle.SunkenInner };
            stNet = new ToolStripStatusLabel("Server: —") { BorderSides = ToolStripStatusLabelBorderSides.All, BorderStyle = Border3DStyle.SunkenInner, Spring = true, TextAlign = ContentAlignment.MiddleRight };
            stUser = new ToolStripStatusLabel("Signed in: " + me.Name + " (" + me.Role + (me.Offline ? ", offline" : "") + ")") { BorderSides = ToolStripStatusLabelBorderSides.All, BorderStyle = Border3DStyle.SunkenInner, ForeColor = T.GreenDk };
            status.Items.AddRange(new ToolStripItem[] { stUser, stReader, stTemplates, stQueue, stNet });

            title = new Title3D { Text = "360 GLOBAL NETWORK LIMITED  ·  Attendance Station", RightInset = 130 };
            var btnLogout = new Button3D { Text = "Log out", Width = 112, Height = 32, Accent = T.Face, Font = T.F(9.5f, true) };
            btnLogout.Click += (s, e) => { if (enrolLearner != null) CancelEnrol(); LoggedOut = true; Close(); };
            title.Controls.Add(btnLogout);
            title.Resize += (s, e) => btnLogout.Location = new Point(title.Width - btnLogout.Width - 14, (title.Height - btnLogout.Height) / 2);
            Controls.Add(tabs);
            Controls.Add(title);
            Controls.Add(status);

            clockTimer = new Timer { Interval = 1000 };
            clockTimer.Tick += (s, e) => title.SetRight(DateTime.Now.ToString("dddd d MMM yyyy   h:mm:ss tt"));
            clockTimer.Start();
            syncTimer = new Timer { Interval = 5 * 60 * 1000 };
            syncTimer.Tick += async (s, e) => { await FlushQueue(); await LoadData(false); };
            rosterTimer = new Timer { Interval = 30 * 1000 };   // picks up sign-ins/outs made at other stations or on the website
            rosterTimer.Tick += async (s, e) => { if (mode != Mode.Enrol) await RefreshRoster(); };
            resetTimer = new Timer { Interval = 7000 };
            resetTimer.Tick += (s, e) => { resetTimer.Stop(); ShowIdle(); };
        }

        TabPage BuildAttendanceTab()
        {
            var page = new TabPage("  Attendance  ") { BackColor = T.Face };

            /* ---- mode bar: SIGN IN / SIGN OUT / AUTO + counters ---- */
            var bar = new Panel3D { Dock = DockStyle.Top, Height = 84, Padding = new Padding(10, 8, 10, 8) };
            var lblMode = new Label { Text = "WHAT SHOULD A SCAN DO?", AutoSize = true, Left = 14, Top = 8, Font = T.F(8f, true), ForeColor = T.Shadow, BackColor = T.Face };
            btnIn = new Button3D { Text = "▶  SIGN IN", Accent = T.Green, Toggle = true, Left = 14, Top = 26, Width = 190, Height = 48, Font = T.F(13f, true) };
            btnOut = new Button3D { Text = "■  SIGN OUT", Accent = T.Red, Toggle = true, Left = 210, Top = 26, Width = 190, Height = 48, Font = T.F(13f, true) };
            btnAuto = new Button3D { Text = "⇄  AUTO", Accent = T.Blue, Toggle = true, Left = 406, Top = 26, Width = 150, Height = 48, Font = T.F(13f, true), Checked = true };
            btnIn.Click += (s, e) => SetScanMode(ScanMode.SignIn);
            btnOut.Click += (s, e) => SetScanMode(ScanMode.SignOut);
            btnAuto.Click += (s, e) => SetScanMode(ScanMode.Auto);
            lcdNone = new Lcd3D { Caption = "NOT YET", Glow = Color.FromArgb(200, 200, 200), Dock = DockStyle.Right, Width = 104 };
            lcdOut = new Lcd3D { Caption = "SIGNED OUT", Glow = Color.FromArgb(255, 120, 100), Dock = DockStyle.Right, Width = 104 };
            lcdIn = new Lcd3D { Caption = "SIGNED IN", Glow = Color.FromArgb(120, 255, 140), Dock = DockStyle.Right, Width = 104 };
            bar.Controls.Add(lcdIn); bar.Controls.Add(lcdOut); bar.Controls.Add(lcdNone);   // docked right: the last one added sits furthest right
            bar.Controls.AddRange(new Control[] { lblMode, btnIn, btnOut, btnAuto });

            /* ---- left: scan card ---- */
            var split = new TableLayoutPanel { Dock = DockStyle.Fill, ColumnCount = 2, Padding = new Padding(8, 10, 8, 8), BackColor = T.Face };
            split.ColumnStyles.Add(new ColumnStyle(SizeType.Percent, 40));
            split.ColumnStyles.Add(new ColumnStyle(SizeType.Percent, 60));

            var card = new Panel3D { Dock = DockStyle.Fill, Raised = false, BackColor = Color.White, Margin = new Padding(0, 0, 10, 0), Padding = new Padding(6) };
            lblBanner = new Label { Dock = DockStyle.Top, Height = 62, TextAlign = ContentAlignment.MiddleCenter, ForeColor = Color.White, Font = T.F(14f, true) };
            photo = new PictureBox { Size = new Size(160, 192), SizeMode = PictureBoxSizeMode.Zoom, BackColor = Color.FromArgb(236, 234, 228), BorderStyle = BorderStyle.Fixed3D };
            lblPrompt = new Label { Text = "Place your finger\non the scanner", ForeColor = T.Blue, Font = T.F(20f, true), AutoSize = false, TextAlign = ContentAlignment.MiddleCenter, Height = 96, BackColor = Color.White };
            lblName = new Label { ForeColor = T.Ink, Font = T.F(19f, true), AutoSize = false, TextAlign = ContentAlignment.MiddleCenter, Height = 70, BackColor = Color.White };
            lblInfo = new Label { ForeColor = T.Shadow, Font = T.F(10.5f), AutoSize = false, TextAlign = ContentAlignment.MiddleCenter, Height = 26, BackColor = Color.White };
            lblResult = new Label { ForeColor = Color.White, Font = T.F(14f, true), AutoSize = false, TextAlign = ContentAlignment.MiddleCenter, Height = 66, BorderStyle = BorderStyle.Fixed3D };
            card.Controls.Add(photo); card.Controls.Add(lblPrompt); card.Controls.Add(lblName); card.Controls.Add(lblInfo); card.Controls.Add(lblResult);
            card.Controls.Add(lblBanner);
            card.Resize += (s, e) =>
            {
                int w = card.ClientSize.Width, h = card.ClientSize.Height;
                photo.Location = new Point((w - photo.Width) / 2, 76);
                foreach (var l in new Control[] { lblPrompt, lblName, lblInfo, lblResult }) { l.Width = w - 20; l.Left = 10; }
                lblPrompt.Top = 76 + 40; lblName.Top = 76 + 200; lblInfo.Top = lblName.Bottom; lblResult.Top = Math.Max(lblInfo.Bottom + 6, h - lblResult.Height - 12);
            };

            /* ---- right: the register (who is in / out) ---- */
            var right = new Panel3D { Dock = DockStyle.Fill, Padding = new Padding(8) };
            var filterRow = new Panel { Dock = DockStyle.Top, Height = 38, BackColor = T.Face };
            string[] names = { "All", "In", "Out", "Not yet" }; string[] keys = { "all", "in", "out", "none" };
            Color[] cols = { T.Blue, T.Green, T.Red, T.Shadow };
            filterBtns = new Button3D[4];
            for (int i = 0; i < 4; i++)
            {
                var b = new Button3D { Text = names[i], Accent = cols[i], Toggle = true, Left = i * 76, Top = 2, Width = 72, Height = 32, Font = T.F(9f, true), Checked = i == 0, Tag = keys[i] };
                b.Click += (s, e) => { rosterFilter = (string)((Button3D)s).Tag; foreach (var f in filterBtns) f.Checked = f == s; RebuildRoster(); };
                filterBtns[i] = b; filterRow.Controls.Add(b);
            }
            txtRosterSearch = new TextBox { Left = 312, Top = 6, Width = 220, Anchor = AnchorStyles.Top | AnchorStyles.Left | AnchorStyles.Right };
            SetCue(txtRosterSearch, "Search name or reg. no…");
            txtRosterSearch.TextChanged += (s, e) => RebuildRoster();
            filterRow.Controls.Add(txtRosterSearch);

            lvRoster = BuildRoster();

            var actions = new Panel { Dock = DockStyle.Bottom, Height = 136, BackColor = T.Face, Padding = new Padding(0, 8, 0, 0) };
            lblSelected = new Label { Dock = DockStyle.Top, Height = 28, Font = T.F(10f, true), ForeColor = T.Blue, TextAlign = ContentAlignment.MiddleLeft, Text = "Select a learner above to sign them in or out by hand." };
            btnSelIn = new Button3D { Text = "▶  SIGN IN selected", Accent = T.Green, Left = 0, Top = 34, Width = 230, Height = 42, Enabled = false };
            btnSelOut = new Button3D { Text = "■  SIGN OUT selected", Accent = T.Red, Left = 238, Top = 34, Width = 230, Height = 42, Enabled = false };
            btnSelIn.Click += async (s, e) => await SignSelected("in");
            btnSelOut.Click += async (s, e) => await SignSelected("out");
            var lblM = new Label { Text = "No fingerprint? Registration no.:", AutoSize = true, Left = 0, Top = 90, ForeColor = T.Ink };
            txtRegNo = new TextBox { Left = 205, Top = 86, Width = 170, Font = T.F(11f) };
            var btnM = new Button3D { Text = "Go (uses the mode above)", Left = 382, Top = 82, Width = 190, Height = 34, Accent = T.Blue };
            btnM.Click += async (s, e) => await ManualClock();
            txtRegNo.KeyDown += async (s, e) => { if (e.KeyCode == Keys.Enter) { e.SuppressKeyPress = true; await ManualClock(); } };
            actions.Controls.AddRange(new Control[] { lblSelected, btnSelIn, btnSelOut, lblM, txtRegNo, btnM });

            right.Controls.Add(lvRoster); right.Controls.Add(filterRow); right.Controls.Add(actions);

            split.Controls.Add(card, 0, 0);
            split.Controls.Add(right, 1, 0);
            page.Controls.Add(split);
            page.Controls.Add(bar);
            SetScanMode(ScanMode.Auto);
            return page;
        }

        ListView BuildRoster()
        {
            var lv = new ListView
            {
                Dock = DockStyle.Fill, View = View.Details, FullRowSelect = true, HideSelection = false, MultiSelect = false,
                OwnerDraw = true, BorderStyle = BorderStyle.Fixed3D, BackColor = Color.White, Font = T.F(10f), HeaderStyle = ColumnHeaderStyle.Nonclickable
            };
            lv.Columns.Add("Reg. no", 140); lv.Columns.Add("Learner", 230); lv.Columns.Add("Status", 112); lv.Columns.Add("In", 82); lv.Columns.Add("Out", 82);
            lv.SmallImageList = new ImageList { ImageSize = new Size(1, 32) };   // makes the rows taller
            T.SetDoubleBuffered(lv);
            var hdrFont = T.F(9f, true);
            Action<DrawListViewColumnHeaderEventArgs> DrawHeader = e =>
            {
                T.Gradient(e.Graphics, e.Bounds, T.Hi, T.Face);
                T.Bevel(e.Graphics, e.Bounds, true, 1);
                TextRenderer.DrawText(e.Graphics, e.Header.Text, hdrFont, Rectangle.Inflate(e.Bounds, -8, 0), T.Ink, TextFormatFlags.VerticalCenter | TextFormatFlags.Left | TextFormatFlags.SingleLine);
            };
            Action<DrawListViewSubItemEventArgs> DrawCell = e =>
            {
                var l = e.Item.Tag as Learner; if (l == null) return;
                var g = e.Graphics; bool sel = e.Item.Selected;
                Color bg = sel ? T.Blue : (e.ItemIndex % 2 == 0 ? Color.White : Color.FromArgb(242, 240, 234));
                using (var br = new SolidBrush(bg)) g.FillRectangle(br, e.Bounds);
                Color fore = sel ? Color.White : T.Ink;
                var flags = TextFormatFlags.VerticalCenter | TextFormatFlags.Left | TextFormatFlags.SingleLine | TextFormatFlags.EndEllipsis | TextFormatFlags.NoPrefix;
                if (e.ColumnIndex == 2)
                {
                    var chip = Rectangle.Inflate(e.Bounds, -6, -5);
                    string st = l.state ?? "none";
                    Color c = st == "in" ? T.Green : st == "out" ? T.Red : T.Shadow;
                    string label = st == "in" ? "●  IN" : st == "out" ? "■  OUT" : "—  NOT YET";
                    T.Gradient(g, chip, T.Mix(c, Color.White, .3f), T.Mix(c, Color.Black, .2f));
                    T.Bevel(g, chip, true, 1);
                    T.ShadowText(g, label, T.F(8.5f, true), chip, Color.White, TextFormatFlags.HorizontalCenter | TextFormatFlags.VerticalCenter | TextFormatFlags.SingleLine);
                    return;
                }
                if (e.ColumnIndex == 3 && !sel) fore = T.GreenDk;
                if (e.ColumnIndex == 4 && !sel) fore = T.Red;
                TextRenderer.DrawText(g, e.SubItem.Text, e.ColumnIndex == 1 ? T.F(10f, true) : lv.Font, Rectangle.Inflate(e.Bounds, -8, 0), fore, flags);
            };
            lv.DrawColumnHeader += (s, e) =>
            {
                try { DrawHeader(e); } catch (Exception ex) { Log.Write("Roster header", ex); e.DrawDefault = true; }
            };
            lv.DrawItem += (s, e) => { };
            lv.DrawSubItem += (s, e) =>
            {
                try { DrawCell(e); } catch (Exception ex) { Log.Write("Roster cell", ex); e.DrawDefault = true; }
            };
            lv.SelectedIndexChanged += (s, e) => UpdateSelectedLabel();
            lv.DoubleClick += async (s, e) => { var l = SelectedLearner(); if (l != null) await SignSelected(l.state == "in" ? "out" : "in"); };
            return lv;
        }

        TabPage BuildEnrolTab()
        {
            var page = new TabPage("  Enrol fingerprint  ") { Padding = new Padding(14), BackColor = T.Face };
            var left = new Panel { Dock = DockStyle.Left, Width = 480, Padding = new Padding(0, 0, 16, 0), BackColor = T.Face };
            txtSearch = new TextBox { Dock = DockStyle.Top, Font = T.F(10.5f) };
            SetCue(txtSearch, "Search registration number or name…");
            var btnRefresh = new Button3D { Text = "Refresh list", Dock = DockStyle.Top, Height = 34 };
            btnRefresh.Click += async (s, e) => await LoadData(true);
            lstLearners = new ListBox { Dock = DockStyle.Fill, IntegralHeight = false, Font = T.F(10.5f), BorderStyle = BorderStyle.Fixed3D, BackColor = Color.White };
            txtSearch.TextChanged += (s, e) => FilterLearners();
            left.Controls.Add(lstLearners); left.Controls.Add(btnRefresh); left.Controls.Add(txtSearch);
            left.Controls.Add(new Label { Text = "Approved learners (✓ = already has a fingerprint)", Dock = DockStyle.Top, Height = 26, Font = T.F(9.5f, true) });

            var panel = new FlowLayoutPanel { Dock = DockStyle.Fill, FlowDirection = FlowDirection.TopDown, WrapContents = false, AutoScroll = true, BackColor = T.Face };
            panel.Controls.Add(new Label { Text = "Finger", AutoSize = true, Margin = new Padding(0, 8, 0, 2), Font = T.F(9.5f, true) });
            cboFinger = new ComboBox { DropDownStyle = ComboBoxStyle.DropDownList, Width = 260 };
            cboFinger.Items.AddRange(new object[] { "Right index", "Right thumb", "Right middle", "Left index", "Left thumb", "Left middle", "Right ring", "Left ring", "Right little", "Left little" });
            cboFinger.SelectedIndex = 0;
            panel.Controls.Add(cboFinger);
            btnStartEnrol = new Button3D { Text = "Start enrolment", Width = 260, Height = 44, Accent = T.Green, Margin = new Padding(0, 10, 0, 4) };
            btnStartEnrol.Click += (s, e) => StartEnrol();
            btnCancelEnrol = new Button3D { Text = "Cancel", Width = 260, Height = 36, Enabled = false };
            btnCancelEnrol.Click += (s, e) => CancelEnrol("Enrolment cancelled.");
            prgEnrol = new ProgressBar { Width = 400, Height = 20, Maximum = 4, Margin = new Padding(0, 12, 0, 4) };
            lblEnrol = new Label { Width = 520, Height = 84, Font = T.F(12.5f, true), Text = "Select a learner, choose a finger, then click Start enrolment." };
            panel.Controls.AddRange(new Control[] { btnStartEnrol, btnCancelEnrol, prgEnrol, lblEnrol });
            panel.Controls.Add(new Label { AutoSize = false, Width = 520, Height = 62, ForeColor = Color.DimGray, Text = "Tips: enrol the right index finger (or thumb) for everyone. Press flat in the centre of the glass and lift between scans. Enrol a second finger for anyone with worn or injured fingers." });

            panel.Controls.Add(new Label { Text = "Delete fingerprints (admin only; the learner can then enrol again)", AutoSize = true, Margin = new Padding(0, 14, 0, 4), Font = T.F(9.5f, true), ForeColor = T.Red });
            btnClearLearner = new Button3D { Text = "Clear ALL fingerprints of the selected learner", Width = 400, Height = 38, Accent = T.Amber };
            btnClearFinger = new Button3D { Text = "Clear only the finger chosen above", Width = 400, Height = 38, Accent = T.Amber, Margin = new Padding(3, 6, 3, 3) };
            btnClearAll = new Button3D { Text = "Clear EVERY learner's fingerprints…", Width = 400, Height = 38, Accent = T.Red, Margin = new Padding(3, 6, 3, 3), Visible = me.IsAdmin };
            btnClearLearner.Click += async (s, e) => await ResetSelected(false);
            btnClearFinger.Click += async (s, e) => await ResetSelected(true);
            btnClearAll.Click += async (s, e) => await ResetEverything();
            if (me.IsAdmin) panel.Controls.AddRange(new Control[] { btnClearLearner, btnClearFinger, btnClearAll });
            else panel.Controls.Add(new Label { Text = "Only an admin account can delete fingerprints.", AutoSize = true, ForeColor = Color.DimGray });

            page.Controls.Add(panel);
            page.Controls.Add(left);
            return page;
        }

        /// <summary>Removes the selected learner's fingerprints on the website, then reloads the local copy.</summary>
        async Task ResetSelected(bool oneFinger)
        {
            if (!me.IsAdmin) return;
            var l = lstLearners.SelectedItem as Learner;
            if (l == null) { MessageBox.Show(this, "Select a learner in the list first.", "Reset fingerprints", MessageBoxButtons.OK, MessageBoxIcon.Information); return; }
            if (me.Offline || string.IsNullOrEmpty(me.Token)) { MessageBox.Show(this, "You signed in without the internet, so fingerprints cannot be reset. Log out and sign in again while online.", "Reset fingerprints", MessageBoxButtons.OK, MessageBoxIcon.Warning); return; }
            string finger = oneFinger ? (string)cboFinger.SelectedItem : null;
            if (string.IsNullOrEmpty(l.fingers)) { MessageBox.Show(this, l.name + " has no fingerprint saved.", "Reset fingerprints", MessageBoxButtons.OK, MessageBoxIcon.Information); return; }
            if (oneFinger && !(", " + l.fingers + ",").Contains(", " + finger + ",")) { MessageBox.Show(this, l.name + " has no “" + finger + "” saved. Saved: " + l.fingers + ".", "Reset fingerprints", MessageBoxButtons.OK, MessageBoxIcon.Information); return; }
            string what = oneFinger ? "the " + finger + " fingerprint" : "ALL fingerprints (" + l.fingers + ")";
            if (MessageBox.Show(this, "Remove " + what + " of\n\n" + l.name + "  (" + l.reg_no + ")?\n\nThey will have to enrol again before they can sign in by fingerprint.", "Reset fingerprints", MessageBoxButtons.YesNo, MessageBoxIcon.Warning, MessageBoxDefaultButton.Button2) != DialogResult.Yes) return;
            try
            {
                var r = await api.ResetFingerprint(l.id, finger);
                lblEnrol.Text = r.message;
                await LoadData(false);
            }
            catch (Exception ex) { MessageBox.Show(this, ex.Message, "Reset fingerprints", MessageBoxButtons.OK, MessageBoxIcon.Warning); }
        }

        async Task ResetEverything()
        {
            if (!me.IsAdmin) return;
            if (me.Offline || string.IsNullOrEmpty(me.Token)) { MessageBox.Show(this, "Sign in while online to do this.", "Reset fingerprints", MessageBoxButtons.OK, MessageBoxIcon.Warning); return; }
            var typed = Prompt("Clear every fingerprint", "This removes the fingerprints of ALL learners. Everyone must enrol again.\nType RESET to continue:", false);
            if (typed == null) return;
            if (typed.Trim() != "RESET") { MessageBox.Show(this, "Nothing was removed. You must type RESET exactly.", "Reset fingerprints", MessageBoxButtons.OK, MessageBoxIcon.Information); return; }
            try
            {
                var r = await api.ResetAllFingerprints();
                lblEnrol.Text = r.message;
                await LoadData(false);
            }
            catch (Exception ex) { MessageBox.Show(this, ex.Message, "Reset fingerprints", MessageBoxButtons.OK, MessageBoxIcon.Warning); }
        }

        TabPage BuildSettingsTab()
        {
            var page = new TabPage("  Settings  ") { Padding = new Padding(20), BackColor = T.Face };
            var p = new FlowLayoutPanel { Dock = DockStyle.Fill, FlowDirection = FlowDirection.TopDown, WrapContents = false, BackColor = T.Face };
            p.Controls.Add(new Label { Text = "API URL (Admin → Attendance → Scanner setup)", AutoSize = true });
            txtUrl = new TextBox { Width = 620, Text = cfg.ApiUrl };
            p.Controls.Add(txtUrl);
            p.Controls.Add(new Label { Text = "API key", AutoSize = true, Margin = new Padding(0, 12, 0, 0) });
            txtKey = new TextBox { Width = 620, Text = cfg.ApiKey, UseSystemPasswordChar = true };
            p.Controls.Add(txtKey);
            p.Controls.Add(new Label { Text = "Fingerprint reader", AutoSize = true, Margin = new Padding(0, 12, 0, 0) });
            cboReader = new ComboBox { Width = 620, DropDownStyle = ComboBoxStyle.DropDownList };
            p.Controls.Add(cboReader);
            p.Controls.Add(new Label { Text = "Admin PIN (optional). If set, signing a learner in or out by hand from the register asks for it.", AutoSize = true, Margin = new Padding(0, 12, 0, 0) });
            txtPin = new TextBox { Width = 200, Text = cfg.AdminPin, UseSystemPasswordChar = true };
            p.Controls.Add(txtPin);
            var btns = new FlowLayoutPanel { AutoSize = true, Margin = new Padding(0, 16, 0, 0), BackColor = T.Face };
            var btnTest = new Button3D { Text = "Test connection", Width = 170, Height = 38 };
            var btnSave = new Button3D { Text = "Save & restart reader", Width = 210, Height = 38, Accent = T.Green };
            btnTest.Click += async (s, e) => { ApplySettings(false); lblTest.Text = "Testing…"; try { lblTest.Text = "Connected to " + await api.Ping(); lblTest.ForeColor = T.Green; } catch (Exception ex) { lblTest.Text = ex.Message; lblTest.ForeColor = T.Red; } };
            btnSave.Click += async (s, e) => { ApplySettings(true); await StartUp(); };
            btns.Controls.Add(btnTest); btns.Controls.Add(btnSave);
            p.Controls.Add(btns);
            lblTest = new Label { AutoSize = true, Margin = new Padding(0, 10, 0, 0) };
            p.Controls.Add(lblTest);
            page.Controls.Add(p);
            return page;
        }

        static void SetCue(TextBox tb, string cue)
        {
            tb.ForeColor = Color.Gray; tb.Text = cue;
            tb.GotFocus += (s, e) => { if (tb.Text == cue) { tb.Text = ""; tb.ForeColor = SystemColors.WindowText; } };
            tb.LostFocus += (s, e) => { if (tb.Text == "") { tb.Text = cue; tb.ForeColor = Color.Gray; } };
            tb.Tag = cue;
        }

        static string CueText(TextBox tb) => tb.Text == (string)tb.Tag ? "" : tb.Text.Trim();

        void ApplySettings(bool save)
        {
            cfg.ApiUrl = txtUrl.Text.Trim();
            cfg.ApiKey = txtKey.Text.Trim();
            cfg.AdminPin = txtPin.Text.Trim();
            cfg.ReaderIndex = Math.Max(0, cboReader.SelectedIndex);
            if (save) cfg.Save();
            api = new ApiClient(cfg) { StaffToken = me.Token };
        }

        /* ================= Scan mode ================= */
        string ModeStr() => scanMode == ScanMode.SignIn ? "in" : scanMode == ScanMode.SignOut ? "out" : null;

        void SetScanMode(ScanMode m)
        {
            scanMode = m;
            btnIn.Checked = m == ScanMode.SignIn; btnOut.Checked = m == ScanMode.SignOut; btnAuto.Checked = m == ScanMode.Auto;
            if (m == ScanMode.SignIn) { lblBanner.BackColor = T.Green; lblBanner.Text = "SIGN-IN MODE\nevery scan signs the learner IN"; }
            else if (m == ScanMode.SignOut) { lblBanner.BackColor = T.Red; lblBanner.Text = "SIGN-OUT MODE\nevery scan signs the learner OUT"; }
            else { lblBanner.BackColor = T.Blue; lblBanner.Text = "AUTO MODE\nfirst scan signs IN, the next scan signs OUT"; }
            lblBanner.Font = T.F(12.5f, true);
            if (lblResult != null && lblPrompt != null && lblPrompt.Visible) ShowIdle();
        }

        /* ================= Start-up & data ================= */
        async Task StartUp()
        {
            Log.Info("StartUp: begin");
            reader?.Dispose(); reader = null;
            try
            {
                cboReader.Items.Clear();
                foreach (var n in FingerprintReader.ListReaders()) cboReader.Items.Add(n);
                if (cboReader.Items.Count > 0) cboReader.SelectedIndex = Math.Min(cfg.ReaderIndex, cboReader.Items.Count - 1);

                Log.Info("StartUp: readers listed (" + cboReader.Items.Count + ")");
                reader = new FingerprintReader();
                reader.Open(cfg.ReaderIndex);
                Log.Info("StartUp: reader opened");
                reader.FingerCaptured += fmd => BeginInvoke(new Action(async () => await OnFinger(fmd)));
                reader.Status += msg => BeginInvoke(new Action(() => ShowMessage(msg, T.Amber)));
                reader.Start();
                stReader.Text = "Reader: " + reader.ReaderName;
            }
            catch (Exception ex)
            {
                stReader.Text = "Reader: not connected";
                reader?.Dispose(); reader = null;
                MessageBox.Show(this, ex.Message, "Fingerprint reader", MessageBoxButtons.OK, MessageBoxIcon.Warning);
            }
            Log.Info("StartUp: reader step finished");
            mode = tabs.SelectedIndex == 0 ? Mode.Attendance : Mode.Idle;
            ShowIdle();
            if (string.IsNullOrEmpty(cfg.ApiKey)) { tabs.SelectedIndex = 2; lblTest.Text = "Enter the API URL and key from the website, then click Save."; return; }
            Log.Info("StartUp: flushing queue");
            await FlushQueue();
            Log.Info("StartUp: loading data");
            await LoadData(true);
            Log.Info("StartUp: data loaded");
            syncTimer.Start(); rosterTimer.Start();
        }

        async Task LoadData(bool showErrors)
        {
            try
            {
                var list = await api.GetLearners();
                var tpl = await api.GetTemplates();
                learners = list.ToDictionary(l => l.id);
                gallery.Clear(); galleryOwner.Clear();
                foreach (var t in tpl)
                {
                    try { gallery.Add(FingerprintReader.FromXml(t.fmd)); galleryOwner.Add(t.registration_id); } catch { /* skip bad template */ }
                }
                stTemplates.Text = $"Fingerprints: {gallery.Count} ({learners.Count} learners)";
                stNet.Text = "Server: online · synced " + DateTime.Now.ToString("h:mm tt");
                FilterLearners(); RebuildRoster();
            }
            catch (Exception ex)
            {
                stNet.Text = "Server: offline (" + ex.Message + ")";
                if (showErrors && gallery.Count == 0) ShowMessage("Cannot reach the website: " + ex.Message, T.Red);
            }
        }

        /// <summary>Light refresh: only who is in / out today (the fingerprint templates are not downloaded again).</summary>
        async Task RefreshRoster()
        {
            try
            {
                var list = await api.GetLearners();
                learners = list.ToDictionary(l => l.id);
                stNet.Text = "Server: online · synced " + DateTime.Now.ToString("h:mm tt");
                RebuildRoster();
            }
            catch (Exception ex) { stNet.Text = "Server: offline (" + ex.Message + ")"; }
        }

        async Task FlushQueue()
        {
            try { if (await api.FlushQueue() > 0) await RefreshRoster(); } catch { }
            stQueue.Text = "Offline queue: " + api.QueueCount;
        }

        void FilterLearners()
        {
            var q = CueText(txtSearch).ToLowerInvariant();
            lstLearners.BeginUpdate();
            lstLearners.Items.Clear();
            foreach (var l in learners.Values.Where(l => q == "" || (l.reg_no ?? "").ToLowerInvariant().Contains(q) || (l.name ?? "").ToLowerInvariant().Contains(q)).OrderBy(l => l.name))
                lstLearners.Items.Add(l);
            lstLearners.EndUpdate();
        }

        /* ================= The register ================= */
        void RebuildRoster()
        {
            if (lvRoster == null) return;
            int keep = SelectedLearner()?.id ?? -1;
            var q = CueText(txtRosterSearch).ToLowerInvariant();
            lvRoster.BeginUpdate();
            lvRoster.Items.Clear();
            foreach (var l in learners.Values.OrderBy(l => l.name))
            {
                var st = l.state ?? "none";
                if (rosterFilter != "all" && st != rosterFilter) continue;
                if (q != "" && !((l.reg_no ?? "").ToLowerInvariant().Contains(q) || (l.name ?? "").ToLowerInvariant().Contains(q))) continue;
                var it = new ListViewItem(new[] { l.reg_no ?? "", l.name ?? "", "", l.time_in ?? "", l.time_out ?? "" }) { Tag = l };
                lvRoster.Items.Add(it);
                if (l.id == keep) it.Selected = true;
            }
            lvRoster.EndUpdate();
            lcdIn.Set(learners.Values.Count(l => l.state == "in").ToString());
            lcdOut.Set(learners.Values.Count(l => l.state == "out").ToString());
            lcdNone.Set(learners.Values.Count(l => string.IsNullOrEmpty(l.state) || l.state == "none").ToString());
            UpdateSelectedLabel();
        }

        Learner SelectedLearner() => lvRoster != null && lvRoster.SelectedItems.Count > 0 ? lvRoster.SelectedItems[0].Tag as Learner : null;

        void UpdateSelectedLabel()
        {
            var l = SelectedLearner();
            btnSelIn.Enabled = btnSelOut.Enabled = l != null;
            if (l == null) { lblSelected.Text = "Select a learner above to sign them in or out by hand."; lblSelected.ForeColor = T.Blue; return; }
            string st = l.state == "in" ? "is IN since " + l.time_in : l.state == "out" ? "is OUT (left " + l.time_out + ")" : "has not signed in today";
            lblSelected.Text = l.name + " " + st;
            lblSelected.ForeColor = l.state == "in" ? T.GreenDk : l.state == "out" ? T.Red : T.Blue;
        }

        bool AdminOk()
        {
            if (string.IsNullOrEmpty(cfg.AdminPin) || DateTime.Now < adminUntil) return true;
            var pin = Prompt("Admin PIN", "Enter the admin PIN to sign learners in or out by hand:");
            if (pin == null) return false;
            if (pin == cfg.AdminPin) { adminUntil = DateTime.Now.AddMinutes(5); return true; }
            MessageBox.Show(this, "Wrong PIN.", "Admin PIN", MessageBoxButtons.OK, MessageBoxIcon.Warning);
            return false;
        }

        string Prompt(string caption, string text, bool secret = true)
        {
            using (var f = new Form { Text = caption, FormBorderStyle = FormBorderStyle.FixedDialog, StartPosition = FormStartPosition.CenterParent, ClientSize = new Size(390, 150), MaximizeBox = false, MinimizeBox = false, BackColor = T.Face, Font = Font })
            {
                var l = new Label { Left = 14, Top = 14, Width = 360, Height = 40, Text = text };
                var tb = new TextBox { Left = 14, Top = 60, Width = 360, UseSystemPasswordChar = secret };
                var ok = new Button3D { Text = "OK", Left = 196, Top = 100, Width = 84, Height = 34, Accent = T.Green };
                var cn = new Button3D { Text = "Cancel", Left = 290, Top = 100, Width = 84, Height = 34 };
                ok.Click += (s, e) => f.DialogResult = DialogResult.OK;
                cn.Click += (s, e) => f.DialogResult = DialogResult.Cancel;
                tb.KeyDown += (s, e) => { if (e.KeyCode == Keys.Enter) { e.SuppressKeyPress = true; f.DialogResult = DialogResult.OK; } };
                f.Controls.AddRange(new Control[] { l, tb, ok, cn });
                return f.ShowDialog(this) == DialogResult.OK ? tb.Text : null;
            }
        }

        /// <summary>The admin signs the selected learner in or out, at will, with no fingerprint.</summary>
        async Task SignSelected(string m)
        {
            var l = SelectedLearner();
            if (l == null || !AdminOk()) return;
            await ClockLearner(l, m, true);
        }

        /* ================= Scans ================= */
        async Task OnFinger(Fmd fmd)
        {
            if (mode == Mode.Attendance) await HandleAttendance(fmd);
            else if (mode == Mode.Enrol) await HandleEnrolScan(fmd);
        }

        async Task HandleAttendance(Fmd probe)
        {
            int idx = FingerprintReader.Identify(probe, gallery);
            if (idx < 0) { ShowResult(null, "Fingerprint not recognised — try again or see the admin desk.", T.Red); Beep(false); return; }
            int rid = galleryOwner[idx];
            if (rid == lastRid && (DateTime.Now - lastRidAt).TotalSeconds < 8) return; // ignore double taps
            lastRid = rid; lastRidAt = DateTime.Now;
            Learner learner; learners.TryGetValue(rid, out learner);
            await ClockLearner(learner ?? new Learner { id = rid, name = "Learner #" + rid }, ModeStr(), false);
        }

        /// <summary>One sign-in / sign-out (fingerprint or by hand). m = "in", "out" or null for automatic.</summary>
        async Task ClockLearner(Learner learner, string m, bool manual)
        {
            try
            {
                var r = await api.Clock(learner.id, null, m, manual);
                ApplyResult(learner.id, r);
                ShowClock(r);
            }
            catch (Exception ex) when (ex is HttpRequestException || ex is TaskCanceledException)
            {
                api.Queue(learner.id, m, manual);
                stQueue.Text = "Offline queue: " + api.QueueCount;
                string act = m ?? (learner.state == "in" ? "out" : "in");
                var now = DateTime.Now.ToString("h:mm tt");
                if (act == "in") { learner.state = "in"; learner.time_in = now; learner.time_out = ""; }
                else { learner.state = "out"; learner.time_out = now; }
                RebuildRoster();
                ShowResult(learner.name, "Saved offline — signed " + act.ToUpper() + " at " + now + " (will sync automatically)", T.Amber, "", act == "in" ? T.Green : T.Red);
                Beep(true);
            }
            catch (Exception ex) { ShowResult(learner.name, ex.Message, T.Red); }
        }

        void ApplyResult(int rid, ClockResult r)
        {
            Learner l;
            if (r == null || !learners.TryGetValue(rid, out l)) return;
            if (r.ok && r.action == "in") { l.state = "in"; l.time_in = r.time; l.time_out = ""; }
            else if (r.ok && r.action == "out") { l.state = "out"; l.time_out = r.time; }
            RebuildRoster();
            if (r != null && r.action == "already") { var _ = RefreshRoster(); }   // the website knows better: re-read the register
        }

        async Task ManualClock()
        {
            var reg = txtRegNo.Text.Trim();
            if (reg == "") return;
            if (!AdminOk()) return;
            try
            {
                var r = await api.ClockByRegNo(reg, ModeStr());
                var l = learners.Values.FirstOrDefault(x => string.Equals(x.reg_no, reg, StringComparison.OrdinalIgnoreCase));
                if (l != null) ApplyResult(l.id, r); else { var _ = RefreshRoster(); }
                ShowClock(r); txtRegNo.Clear();
            }
            catch (Exception ex) { ShowResult(null, "Could not reach the website: " + ex.Message, T.Red); }
        }

        async void ShowClock(ClockResult r)
        {
            if (r == null || !r.ok) { ShowResult(r?.name, r?.message ?? "Failed.", T.Red); Beep(false); return; }
            var color = r.action == "in" ? T.Green : r.action == "out" ? T.Red : T.Amber;
            string head = r.action == "in" ? "▶  SIGNED IN" : r.action == "out" ? "■  SIGNED OUT" : "!  " + r.message;
            var text = r.action == "already" ? head : $"{head}\n{r.time}" + (r.late ? "  ·  late" : "");
            ShowResult(r.name, text, color, $"{r.reg_no}  ·  {r.skill}", color);
            Beep(r.action != "already");
            photo.Image = null;
            var url = api.Absolute(r.passport);
            if (url != null)
            {
                var bytes = await api.Download(url);
                if (bytes != null) try { photo.Image = Image.FromStream(new MemoryStream(bytes)); } catch { }
            }
        }

        void StartEnrol()
        {
            if (reader == null) { MessageBox.Show(this, "The fingerprint reader is not connected.", "Enrol"); return; }
            if (!(lstLearners.SelectedItem is Learner l)) { lblEnrol.Text = "Select a learner from the list first."; lblEnrol.ForeColor = T.Red; return; }
            if (!string.IsNullOrEmpty(l.fingers) && l.fingers.Contains(cboFinger.Text) &&
                MessageBox.Show(this, $"{l.name} already has the {cboFinger.Text} enrolled. Replace it?", "Enrol", MessageBoxButtons.YesNo) != DialogResult.Yes) return;
            enrolLearner = l;
            enrolScans.Clear();
            prgEnrol.Value = 0;
            mode = Mode.Enrol;
            btnStartEnrol.Enabled = false; btnCancelEnrol.Enabled = true; lstLearners.Enabled = false; cboFinger.Enabled = false;
            lblEnrol.ForeColor = T.Ink;
            lblEnrol.Text = $"{l.name}\nPlace the {cboFinger.Text.ToLower()} finger on the reader (scan 1 of 4).";
        }

        void CancelEnrol(string msg = null)
        {
            if (enrolLearner == null && msg == null) return;
            enrolLearner = null; enrolScans.Clear(); prgEnrol.Value = 0;
            if (mode == Mode.Enrol) mode = Mode.Idle;
            btnStartEnrol.Enabled = true; btnCancelEnrol.Enabled = false; lstLearners.Enabled = true; cboFinger.Enabled = true;
            if (msg != null) { lblEnrol.Text = msg; lblEnrol.ForeColor = Color.DimGray; }
        }

        async Task HandleEnrolScan(Fmd scan)
        {
            if (enrolLearner == null) return;
            if (enrolScans.Count == 0)
            {
                int idx = FingerprintReader.Identify(scan, gallery);
                if (idx >= 0 && galleryOwner[idx] != enrolLearner.id)
                {
                    Learner other; learners.TryGetValue(galleryOwner[idx], out other);
                    CancelEnrol($"Stopped: this finger is already enrolled for {(other?.name ?? "another learner")} ({other?.reg_no}).");
                    lblEnrol.ForeColor = T.Red; Beep(false);
                    return;
                }
            }
            enrolScans.Add(scan);
            prgEnrol.Value = Math.Min(prgEnrol.Maximum, enrolScans.Count);
            Beep(true);
            if (enrolScans.Count < 4) { lblEnrol.Text = $"{enrolLearner.name}\nGood. Lift and place the same finger again (scan {enrolScans.Count + 1} of 4)."; return; }

            Fmd template;
            try { template = FingerprintReader.TryCreateEnrollment(enrolScans); }
            catch (Exception ex) { var who = enrolLearner; CancelEnrol(ex.Message); lblEnrol.ForeColor = T.Red; lstLearners.SelectedItem = who; return; }
            if (template == null)
            {
                if (enrolScans.Count >= 8) { CancelEnrol("Could not build a good template. Clean the glass and try again."); lblEnrol.ForeColor = T.Red; }
                else lblEnrol.Text = $"{enrolLearner.name}\nOne more scan please…";
                return;
            }
            var learner = enrolLearner; var finger = cboFinger.Text;
            lblEnrol.Text = "Saving to the website…";
            mode = Mode.Idle;
            try
            {
                await api.Enroll(learner.id, finger, FingerprintReader.ToXml(template));
                CancelEnrol($"✓ {finger} enrolled for {learner.name} ({learner.reg_no}).");
                lblEnrol.ForeColor = T.Green;
                await LoadData(false);
            }
            catch (Exception ex)
            {
                CancelEnrol("Could not save: " + ex.Message + "  — check the connection and enrol again.");
                lblEnrol.ForeColor = T.Red;
            }
        }

        /* ================= Display helpers ================= */
        void ShowIdle()
        {
            photo.Image = null; photo.Visible = false;
            lblPrompt.Visible = true; lblName.Visible = lblInfo.Visible = false;
            string what = scanMode == ScanMode.SignIn ? "Scan to sign IN" : scanMode == ScanMode.SignOut ? "Scan to sign OUT" : "Scan once to sign IN · scan again to sign OUT";
            lblResult.Text = what;
            lblResult.BackColor = scanMode == ScanMode.SignIn ? T.Green : scanMode == ScanMode.SignOut ? T.Red : T.Blue;
            lblResult.ForeColor = Color.White; lblResult.Font = T.F(12.5f, true);
        }

        void ShowResult(string name, string message, Color color, string info = "", Color? stamp = null)
        {
            photo.Visible = name != null; photo.Image = null;
            lblPrompt.Visible = name == null;
            lblName.Visible = name != null; lblName.Text = name ?? "";
            lblInfo.Visible = !string.IsNullOrEmpty(info); lblInfo.Text = info;
            lblResult.Text = message; lblResult.BackColor = stamp ?? color; lblResult.ForeColor = Color.White; lblResult.Font = T.F(14f, true);
            resetTimer.Stop(); resetTimer.Start();
        }

        void ShowMessage(string msg, Color color)
        {
            if (mode == Mode.Enrol) { lblEnrol.Text = (enrolLearner?.name ?? "") + "\n" + msg; return; }
            if (tabs.SelectedIndex == 0) ShowResult(null, msg, color);
        }

        static void Beep(bool ok)
        {
            try { if (ok) System.Media.SystemSounds.Asterisk.Play(); else System.Media.SystemSounds.Hand.Play(); } catch { }
        }
    }
}
