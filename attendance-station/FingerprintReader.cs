using System;
using System.Collections.Generic;
using System.Threading;
using DPUruNet;

namespace AttendanceStation
{
    /// <summary>
    /// Wraps the DigitalPersona U.are.U SDK (DPUruNet) for the U.are.U 4500 reader:
    /// a background capture loop, FMD extraction, 4-scan enrolment and 1:N identification.
    /// </summary>
    public sealed class FingerprintReader : IDisposable
    {
        // False-match rate 1 in 100,000 (DigitalPersona's recommended default).
        const int PROBABILITY_ONE = 0x7fffffff;
        public const int THRESHOLD = PROBABILITY_ONE / 100000;

        Reader reader;
        Thread loop;
        volatile bool running;

        /// <summary>Raised on the capture thread with a good-quality ANSI FMD for every scan.</summary>
        public event Action<Fmd> FingerCaptured;
        /// <summary>Raised on the capture thread with a status / problem message.</summary>
        public event Action<string> Status;

        public string ReaderName { get; private set; }

        public static List<string> ListReaders()
        {
            var names = new List<string>();
            foreach (Reader r in ReaderCollection.GetReaders()) names.Add(r.Description.Name);
            return names;
        }

        public void Open(int index = 0)
        {
            var readers = ReaderCollection.GetReaders();
            if (readers.Count == 0) throw new Exception("No fingerprint reader found. Plug in the U.are.U 4500 and install the DigitalPersona driver / runtime.");
            reader = readers[Math.Min(Math.Max(index, 0), readers.Count - 1)];
            ReaderName = reader.Description.Name;

            var rc = reader.Open(Constants.CapturePriority.DP_PRIORITY_COOPERATIVE);
            if (rc != Constants.ResultCode.DP_SUCCESS) throw new Exception("Could not open the reader: " + rc);

            reader.GetStatus();
            if (reader.Status.Status == Constants.ReaderStatuses.DP_STATUS_NEED_CALIBRATION) reader.Calibrate();
        }

        public void Start()
        {
            if (reader == null || running) return;
            running = true;
            loop = new Thread(CaptureLoop) { IsBackground = true, Name = "FingerprintCapture" };
            loop.Start();
        }

        public void Stop()
        {
            running = false;
            try { reader?.CancelCapture(); } catch { }
            loop?.Join(3000);
            loop = null;
        }

        void CaptureLoop()
        {
            while (running)
            {
                try
                {
                    reader.GetStatus();
                    var st = reader.Status.Status;
                    if (st == Constants.ReaderStatuses.DP_STATUS_BUSY) { Thread.Sleep(50); continue; }
                    if (st == Constants.ReaderStatuses.DP_STATUS_NEED_CALIBRATION) reader.Calibrate();
                    else if (st != Constants.ReaderStatuses.DP_STATUS_READY) { Status?.Invoke("Reader not ready: " + st); Thread.Sleep(1000); continue; }

                    // Waits up to 5 s for a finger, then loops (lets Stop() take effect).
                    CaptureResult cap = reader.Capture(Constants.Formats.Fid.ANSI, Constants.CaptureProcessing.DP_IMG_PROC_DEFAULT,
                                                       5000, reader.Capabilities.Resolutions[0]);
                    if (!running) break;
                    if (cap.ResultCode != Constants.ResultCode.DP_SUCCESS) { Status?.Invoke("Capture error: " + cap.ResultCode); Thread.Sleep(500); continue; }
                    if (cap.Quality == Constants.CaptureQuality.DP_QUALITY_CANCELED) break;
                    if (cap.Quality == Constants.CaptureQuality.DP_QUALITY_TIMED_OUT || cap.Data == null) continue;
                    if (cap.Quality != Constants.CaptureQuality.DP_QUALITY_GOOD) { Status?.Invoke("Poor scan — press the finger flat and try again."); continue; }

                    DataResult<Fmd> fmd = FeatureExtraction.CreateFmdFromFid(cap.Data, Constants.Formats.Fmd.ANSI);
                    if (fmd.ResultCode != Constants.ResultCode.DP_SUCCESS) { Status?.Invoke("Could not read the fingerprint — try again."); continue; }
                    FingerCaptured?.Invoke(fmd.Data);
                }
                catch (Exception ex)
                {
                    if (!running) break;
                    Status?.Invoke("Reader error: " + ex.Message);
                    Thread.Sleep(1500);
                }
            }
        }

        /// <summary>
        /// Builds an enrolment template from the scans collected so far.
        /// Returns null while more scans are needed (normally 4). Throws if the scans don't match each other.
        /// </summary>
        public static Fmd TryCreateEnrollment(List<Fmd> scans)
        {
            DataResult<Fmd> r = Enrollment.CreateEnrollmentFmd(Constants.Formats.Fmd.ANSI, scans);
            if (r.ResultCode == Constants.ResultCode.DP_SUCCESS) return r.Data;
            if (r.ResultCode == Constants.ResultCode.DP_ENROLLMENT_NOT_READY) return null;
            throw new Exception("Scans did not match each other (" + r.ResultCode + "). Start again with the same finger.");
        }

        /// <summary>1:N search. Returns the index into <paramref name="gallery"/> of the best match, or -1.</summary>
        public static int Identify(Fmd probe, IList<Fmd> gallery)
        {
            if (gallery.Count == 0) return -1;
            IdentifyResult r = Comparison.Identify(probe, 0, gallery, THRESHOLD, 1);
            if (r.ResultCode != Constants.ResultCode.DP_SUCCESS || r.Indexes == null || r.Indexes.Length == 0) return -1;
            return r.Indexes[0][0];
        }

        public static string ToXml(Fmd fmd) => Fmd.SerializeXml(fmd);
        public static Fmd FromXml(string xml) => Fmd.DeserializeXml(xml);

        public void Dispose()
        {
            Stop();
            try { reader?.Dispose(); } catch { }
            reader = null;
        }
    }
}
