using System;
using System.Drawing;
using System.Drawing.Drawing2D;
using System.Windows.Forms;

namespace AttendanceStation
{
    /// <summary>Writes problems to error.log next to the program, so a drawing or start-up fault can be read instead of guessed.</summary>
    static class Log
    {
        static int count;
        static readonly object gate = new object();
        /// <summary>Progress note, written to startup-trace.log (flushed at once, so it survives a freeze).</summary>
        public static void Info(string msg)
        {
            try
            {
                lock (gate)
                    System.IO.File.AppendAllText(System.IO.Path.Combine(AppDomain.CurrentDomain.BaseDirectory, "startup-trace.log"),
                        DateTime.Now.ToString("HH:mm:ss.fff") + "  " + msg + "\r\n");
            }
            catch { }
        }
        public static void Write(string where, Exception ex)
        {
            try
            {
                if (++count > 60) return;
                System.IO.File.AppendAllText(System.IO.Path.Combine(AppDomain.CurrentDomain.BaseDirectory, "error.log"),
                    DateTime.Now.ToString("yyyy-MM-dd HH:mm:ss") + "  " + where + "\r\n" + ex + "\r\n\r\n");
            }
            catch { }
        }
    }

    /// <summary>The classic 3-D look: grey "button face", raised and sunken bevels, lit gradients.</summary>
    static class T
    {
        public static readonly Color Face = Color.FromArgb(212, 208, 200);
        public static readonly Color Hi = Color.FromArgb(244, 242, 238);
        public static readonly Color Shadow = Color.FromArgb(128, 128, 128);
        public static readonly Color Dark = Color.FromArgb(64, 64, 64);
        public static readonly Color Ink = Color.FromArgb(24, 24, 24);
        public static readonly Color Green = Color.FromArgb(8, 134, 31);
        public static readonly Color GreenDk = Color.FromArgb(4, 78, 18);
        public static readonly Color Red = Color.FromArgb(190, 40, 30);
        public static readonly Color Blue = Color.FromArgb(10, 36, 106);
        public static readonly Color Amber = Color.FromArgb(214, 132, 0);
        public static readonly Color Lcd = Color.FromArgb(14, 34, 22);
        public const string FontName = "Tahoma";

        public static Font F(float size, bool bold = false) => new Font(FontName, size, bold ? FontStyle.Bold : FontStyle.Regular);

        public static Color Mix(Color a, Color b, float t) =>
            Color.FromArgb((int)(a.R + (b.R - a.R) * t), (int)(a.G + (b.G - a.G) * t), (int)(a.B + (b.B - a.B) * t));

        /// <summary>Draws the classic two-line bevel inside <paramref name="r"/>.</summary>
        public static void Bevel(Graphics g, Rectangle r, bool raised, int lines = 2)
        {
            if (r.Width < 4 || r.Height < 4) return;
            Color o1 = raised ? Color.White : Shadow, o2 = raised ? Dark : Color.White;
            Color i1 = raised ? Hi : Dark, i2 = raised ? Shadow : Hi;
            Edge(g, r, o1, o2);
            if (lines > 1) Edge(g, Rectangle.Inflate(r, -1, -1), i1, i2);
        }

        static void Edge(Graphics g, Rectangle r, Color topLeft, Color bottomRight)
        {
            int x2 = r.Right - 1, y2 = r.Bottom - 1;
            using (var p1 = new Pen(topLeft)) { g.DrawLine(p1, r.Left, r.Top, x2 - 1, r.Top); g.DrawLine(p1, r.Left, r.Top, r.Left, y2 - 1); }
            using (var p2 = new Pen(bottomRight)) { g.DrawLine(p2, r.Left, y2, x2, y2); g.DrawLine(p2, x2, r.Top, x2, y2); }
        }

        public static void Gradient(Graphics g, Rectangle r, Color top, Color bottom, float angle = 90f)
        {
            if (r.Width < 1 || r.Height < 1) return;
            using (var b = new LinearGradientBrush(r, top, bottom, angle)) g.FillRectangle(b, r);
        }

        public static void ShadowText(Graphics g, string text, Font f, Rectangle r, Color fore, TextFormatFlags flags, bool embossed = true)
        {
            if (embossed) TextRenderer.DrawText(g, text, f, new Rectangle(r.X + 1, r.Y + 1, r.Width, r.Height), fore.GetBrightness() > 0.6f ? Color.FromArgb(40, 40, 40) : Color.White, flags);
            TextRenderer.DrawText(g, text, f, r, fore, flags);
        }

        public static void SetDoubleBuffered(Control c)
        {
            typeof(Control).GetProperty("DoubleBuffered", System.Reflection.BindingFlags.NonPublic | System.Reflection.BindingFlags.Instance)?.SetValue(c, true, null);
        }
    }

    /// <summary>A panel with a raised or sunken bevel.</summary>
    public class Panel3D : Panel
    {
        public bool Raised { get; set; } = true;
        public Panel3D()
        {
            SetStyle(ControlStyles.UserPaint | ControlStyles.AllPaintingInWmPaint | ControlStyles.OptimizedDoubleBuffer | ControlStyles.ResizeRedraw, true);
            BackColor = T.Face;
        }
        protected override void OnPaint(PaintEventArgs e)
        {
            try { e.Graphics.Clear(BackColor); T.Bevel(e.Graphics, ClientRectangle, Raised); }
            catch (Exception ex) { Log.Write("Panel3D.OnPaint", ex); }
        }
    }

    /// <summary>A 3-D push button, or a toggle (used for the SIGN IN / SIGN OUT selector).</summary>
    public class Button3D : Control
    {
        public Color Accent { get; set; } = T.Face;
        public bool Toggle { get; set; }
        bool isChecked, down;
        public bool Checked { get { return isChecked; } set { if (isChecked != value) { isChecked = value; Invalidate(); CheckedChanged?.Invoke(this, EventArgs.Empty); } } }
        public event EventHandler CheckedChanged;

        public Button3D()
        {
            SetStyle(ControlStyles.UserPaint | ControlStyles.AllPaintingInWmPaint | ControlStyles.OptimizedDoubleBuffer | ControlStyles.ResizeRedraw | ControlStyles.Selectable, true);
            Font = T.F(10f, true);
            Size = new Size(120, 36);
            Cursor = Cursors.Hand;
        }

        protected override void OnMouseDown(MouseEventArgs e) { if (e.Button == MouseButtons.Left && Enabled) { down = true; Focus(); Invalidate(); } base.OnMouseDown(e); }
        protected override void OnMouseUp(MouseEventArgs e)
        {
            bool fire = down && ClientRectangle.Contains(e.Location) && Enabled;
            down = false; Invalidate();
            base.OnMouseUp(e);
            if (fire) Fire();
        }
        protected override void OnMouseLeave(EventArgs e) { down = false; Invalidate(); base.OnMouseLeave(e); }
        protected override void OnKeyDown(KeyEventArgs e) { if (e.KeyCode == Keys.Space || e.KeyCode == Keys.Enter) { e.Handled = true; Fire(); } base.OnKeyDown(e); }
        protected override void OnEnabledChanged(EventArgs e) { Invalidate(); base.OnEnabledChanged(e); }
        protected override void OnGotFocus(EventArgs e) { Invalidate(); base.OnGotFocus(e); }
        protected override void OnLostFocus(EventArgs e) { Invalidate(); base.OnLostFocus(e); }
        protected override void OnTextChanged(EventArgs e) { Invalidate(); base.OnTextChanged(e); }

        void Fire() { if (Toggle) Checked = true; OnClick(EventArgs.Empty); }

        protected override void OnPaint(PaintEventArgs e)
        {
            try { Draw(e.Graphics); }
            catch (Exception ex)
            {
                Log.Write("Button3D.OnPaint (" + Text + ")", ex);
                try { e.Graphics.Clear(Accent); TextRenderer.DrawText(e.Graphics, Text, Font, ClientRectangle, Color.Black, TextFormatFlags.HorizontalCenter | TextFormatFlags.VerticalCenter); } catch { }
            }
        }

        void Draw(Graphics g)
        {
            var r = new Rectangle(0, 0, Width, Height);
            g.Clear(T.Face);
            bool pressed = down || (Toggle && Checked);
            bool colored = Accent != T.Face;
            Color top, bot, fore;
            if (!Enabled) { top = T.Hi; bot = T.Face; fore = T.Shadow; }
            else if (Toggle && !Checked) { top = T.Hi; bot = T.Mix(T.Face, Color.Black, .08f); fore = colored ? T.Mix(Accent, Color.Black, .15f) : T.Ink; }
            else if (colored) { top = T.Mix(Accent, Color.White, .32f); bot = T.Mix(Accent, Color.Black, .22f); fore = Color.White; if (pressed) { var t = top; top = bot; bot = t; } }
            else { top = T.Hi; bot = T.Mix(T.Face, Color.Black, .06f); fore = T.Ink; if (pressed) { var t = top; top = bot; bot = t; } }
            T.Gradient(g, Rectangle.Inflate(r, -2, -2), top, bot);
            T.Bevel(g, r, !pressed);
            var textRect = Rectangle.Inflate(r, -4, -3);
            if (pressed) textRect.Offset(1, 1);
            var flags = TextFormatFlags.HorizontalCenter | TextFormatFlags.VerticalCenter | TextFormatFlags.SingleLine | TextFormatFlags.EndEllipsis | TextFormatFlags.NoPrefix;
            T.ShadowText(g, Text, Font, textRect, fore, flags, Enabled && colored && fore == Color.White);
            if (Focused && ShowFocusCues) ControlPaint.DrawFocusRectangle(g, Rectangle.Inflate(r, -5, -5));
        }
    }

    /// <summary>The green gradient title bar with an embossed caption and a right-hand text (the clock).</summary>
    public class Title3D : Control
    {
        public string RightText { get; set; } = "";
        /// <summary>Space kept free at the right edge (for the Log out button).</summary>
        public int RightInset { get; set; }
        public Title3D()
        {
            SetStyle(ControlStyles.UserPaint | ControlStyles.AllPaintingInWmPaint | ControlStyles.OptimizedDoubleBuffer | ControlStyles.ResizeRedraw, true);
            Height = 54; Dock = DockStyle.Top; Font = T.F(17f, true);
        }
        public void SetRight(string s) { if (RightText != s) { RightText = s; Invalidate(); } }
        protected override void OnPaint(PaintEventArgs e)
        {
            try { Draw(e.Graphics); }
            catch (Exception ex)
            {
                Log.Write("Title3D.OnPaint", ex);
                try { e.Graphics.Clear(T.Green); TextRenderer.DrawText(e.Graphics, Text, Font, ClientRectangle, Color.White, TextFormatFlags.VerticalCenter); } catch { }
            }
        }

        void Draw(Graphics g)
        {
            var r = new Rectangle(0, 0, Width, Height);
            T.Gradient(g, r, T.Mix(T.Green, Color.White, .12f), T.GreenDk);
            T.Gradient(g, new Rectangle(0, 0, Width, Height / 2), T.Mix(T.Green, Color.White, .22f), T.Mix(T.Green, Color.White, .12f));
            T.Bevel(g, r, true);
            var flags = TextFormatFlags.VerticalCenter | TextFormatFlags.SingleLine | TextFormatFlags.NoPrefix;
            T.ShadowText(g, Text, Font, new Rectangle(14, 0, Width / 2, Height), Color.White, flags | TextFormatFlags.Left);
            T.ShadowText(g, RightText, T.F(12f, true), new Rectangle(Width / 2 - 14 - RightInset, 0, Width / 2, Height), Color.White, flags | TextFormatFlags.Right);
        }
    }

    /// <summary>A sunken, dark "display" with a small caption and a big lit value (the In / Out / Not yet counters).</summary>
    public class Lcd3D : Control
    {
        public string Caption { get; set; } = "";
        public string Value { get; set; } = "0";
        public Color Glow { get; set; } = Color.FromArgb(120, 255, 140);
        public Lcd3D()
        {
            SetStyle(ControlStyles.UserPaint | ControlStyles.AllPaintingInWmPaint | ControlStyles.OptimizedDoubleBuffer | ControlStyles.ResizeRedraw, true);
            Size = new Size(104, 56);
        }
        public void Set(string v) { if (Value != v) { Value = v; Invalidate(); } }
        protected override void OnPaint(PaintEventArgs e)
        {
            try { Draw(e.Graphics); }
            catch (Exception ex) { Log.Write("Lcd3D.OnPaint", ex); try { e.Graphics.Clear(T.Lcd); } catch { } }
        }

        void Draw(Graphics g)
        {
            var r = new Rectangle(0, 0, Width, Height);
            g.Clear(T.Face);
            T.Gradient(g, Rectangle.Inflate(r, -2, -2), T.Mix(T.Lcd, Color.Black, .35f), T.Lcd);
            T.Bevel(g, r, false);
            var cf = TextFormatFlags.HorizontalCenter | TextFormatFlags.Top | TextFormatFlags.SingleLine | TextFormatFlags.NoPrefix;
            TextRenderer.DrawText(g, Caption, T.F(8f, true), new Rectangle(0, 5, Width, 16), Color.FromArgb(190, 200, 190), cf);
            TextRenderer.DrawText(g, Value, T.F(20f, true), new Rectangle(0, 20, Width, Height - 22), Glow, TextFormatFlags.HorizontalCenter | TextFormatFlags.VerticalCenter | TextFormatFlags.SingleLine);
        }
    }
}
