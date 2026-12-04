import React, { useEffect, useState, useCallback, useRef } from 'react';
import QRCode from 'qrcode';
import jsQR from 'jsqr';
import { QrCode, KeyRound, Clock, RefreshCw, ShieldCheck, CheckCircle2, Home, Camera, CameraOff, ScanLine } from 'lucide-react';
import { api } from '../../api';
import { StatusBadge } from '../StatusBadge';
import { AdminLoadingState, AdminEmptyState, AdminBanner } from '../admin/AdminUi';

export function VolunteerDashboardView() {
  const [data, setData] = useState(null);
  const [qrDataUrl, setQrDataUrl] = useState('');
  const [generatedPin, setGeneratedPin] = useState(null);
  const [campQrInput, setCampQrInput] = useState('');
  const [campPreview, setCampPreview] = useState(null);
  const [scanLoading, setScanLoading] = useState(false);
  const [cameraActive, setCameraActive] = useState(false);
  const videoRef = useRef(null);
  const canvasRef = useRef(null);
  const streamRef = useRef(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(null);
  const [success, setSuccess] = useState(null);

  const load = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      const res = await api.volunteerDashboard();
      const payload = res.data || res;
      setData(payload);
      if (payload?.qr_token) {
        const url = await QRCode.toDataURL(payload.qr_token, { width: 200, margin: 2 });
        setQrDataUrl(url);
      }
    } catch (err) {
      setError(err.message || 'Failed to load Volunteer Dashboard.');
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    load();
  }, [load]);

  const stopCamera = useCallback(() => {
    if (streamRef.current) {
      streamRef.current.getTracks().forEach((t) => t.stop());
      streamRef.current = null;
    }
    setCameraActive(false);
  }, []);

  useEffect(() => () => stopCamera(), [stopCamera]);

  const previewCampQrToken = useCallback(async (token) => {
    const trimmed = (token || '').trim();
    if (!trimmed) return;
    setError(null);
    setSuccess(null);
    setScanLoading(true);
    try {
      const res = await api.volunteerPreviewCampQr(trimmed);
      setCampPreview({ ...(res.data || res), qr_token: trimmed });
      setSuccess(res.message || 'Camp QR verified. Confirm check-in below.');
    } catch (err) {
      setCampPreview(null);
      setError(err.message || 'Unable to verify camp QR.');
    } finally {
      setScanLoading(false);
    }
  }, []);

  useEffect(() => {
    if (!cameraActive) return undefined;
    let rafId = null;

    const tick = () => {
      const video = videoRef.current;
      const canvas = canvasRef.current;
      if (video && canvas && video.readyState === video.HAVE_ENOUGH_DATA) {
        canvas.width = video.videoWidth;
        canvas.height = video.videoHeight;
        const ctx = canvas.getContext('2d');
        ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
        const imageData = ctx.getImageData(0, 0, canvas.width, canvas.height);
        const decoded = jsQR(imageData.data, imageData.width, imageData.height);
        if (decoded?.data) {
          setCampQrInput(decoded.data);
          stopCamera();
          previewCampQrToken(decoded.data);
          return;
        }
      }
      rafId = requestAnimationFrame(tick);
    };

    rafId = requestAnimationFrame(tick);
    return () => {
      if (rafId) cancelAnimationFrame(rafId);
    };
  }, [cameraActive, stopCamera, previewCampQrToken]);

  const startCamera = async () => {
    setError(null);
    if (!navigator.mediaDevices?.getUserMedia) {
      setError('Camera scanning is unavailable in this browser. Paste the Camp QR token below.');
      return;
    }
    try {
      const stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
      streamRef.current = stream;
      if (videoRef.current) {
        videoRef.current.srcObject = stream;
        await videoRef.current.play();
      }
      setCameraActive(true);
    } catch {
      setError('Unable to access camera. Paste the Camp QR token below instead.');
    }
  };

  const handleConfirmCampCheckIn = async () => {
    if (!campPreview?.qr_token) return;
    setError(null);
    setSuccess(null);
    setScanLoading(true);
    try {
      const res = await api.volunteerConfirmCampQrCheckIn(campPreview.qr_token);
      setSuccess(res.message || 'Checked into relief camp successfully.');
      setCampPreview(null);
      setCampQrInput('');
      await load();
    } catch (err) {
      setError(err.message || 'Camp QR check-in failed.');
    } finally {
      setScanLoading(false);
    }
  };

  const handleRegeneratePin = async () => {
    setError(null);
    setSuccess(null);
    try {
      const res = await api.volunteerRegeneratePin();
      setGeneratedPin(res.data);
      setSuccess(res.message);
      await load();
    } catch (err) {
      setError(err.message || 'Unable to generate PIN.');
    }
  };

  if (loading) return <AdminLoadingState label="Loading your QR identity, camp assignments, and duty attendance..." />;

  const vol = data?.volunteer || {};
  const activeAtt = data?.active_attendance;
  const history = data?.attendance_history || [];

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-lg font-bold text-[#172033]">Volunteer Portal — {vol.name}</h2>
          <p className="text-xs text-[#5B6475]">
            Volunteer ID: <strong>{vol.volunteer_code || `VOL-${vol.volunteer_id}`}</strong> · {vol.skills || 'Field Relief'}
          </p>
        </div>
        <button type="button" onClick={load} className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-[#D8DEE8] bg-white text-xs font-semibold hover:bg-slate-50 cursor-pointer">
          <RefreshCw className="w-3.5 h-3.5" /> Refresh
        </button>
      </div>

      <AdminBanner error={error} success={success} onDismiss={() => { setError(null); setSuccess(null); }} />

      {/* QR Code + PIN Card */}
      <div className="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <div className="bg-white rounded-2xl border border-[#D8DEE8] p-5 flex flex-col sm:flex-row items-center gap-5">
          <div className="p-3 rounded-2xl border border-[#D8DEE8] bg-slate-50 shrink-0">
            {qrDataUrl ? (
              <img src={qrDataUrl} alt="Volunteer Verification QR" className="w-40 h-40 rounded-lg" />
            ) : (
              <QrCode className="w-32 h-32 text-slate-300" />
            )}
          </div>
          <div className="space-y-2 text-xs">
            <h3 className="text-sm font-bold text-[#172033] flex items-center gap-1.5">
              <ShieldCheck className="w-4 h-4 text-blue-600" />
              My Camp Check-In QR Code
            </h3>
            <p className="text-[#5B6475]">
              Present this QR code to your Camp Admin upon arrival. The QR stores only a secure verification token with zero personal data.
            </p>
            <div className="p-2 rounded-lg bg-slate-100 font-mono text-[11px] break-all select-all">
              {data?.qr_token}
            </div>
          </div>
        </div>

        <div className="bg-white rounded-2xl border border-[#D8DEE8] p-5 space-y-3 text-xs flex flex-col justify-between">
          <div>
            <h3 className="text-sm font-bold text-[#172033] flex items-center gap-1.5">
              <KeyRound className="w-4 h-4 text-blue-600" />
              One-Time Verification PIN
            </h3>
            <p className="text-[#5B6475] mt-1">
              Use a 6-digit single-use PIN (expires in 15 minutes) if QR camera scanning is unavailable at the camp gate.
            </p>
          </div>

          {generatedPin ? (
            <div className="p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-center space-y-1">
              <p className="text-[11px] font-semibold text-emerald-800">Active One-Time Verification PIN</p>
              <p className="text-2xl font-extrabold font-mono tracking-widest text-emerald-900">{generatedPin.pin}</p>
              <p className="text-[11px] text-emerald-700">Expires: {new Date(generatedPin.expires_at).toLocaleTimeString()}</p>
            </div>
          ) : data?.pin_status?.has_active_pin ? (
            <p className="p-2.5 rounded-xl bg-blue-50 text-blue-800 border border-blue-200 font-semibold">
              An active PIN is currently valid until {new Date(data.pin_status.expires_at).toLocaleTimeString()}.
            </p>
          ) : null}

          <button
            type="button"
            onClick={handleRegeneratePin}
            className="w-full py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-bold cursor-pointer"
          >
            Generate / Regenerate 6-Digit PIN
          </button>
        </div>
      </div>

      {/* Assigned Camp Info */}
      {vol.shelter && (
        <div className="bg-white rounded-2xl border border-[#D8DEE8] p-4 flex items-center gap-3 text-xs">
          <Home className="w-5 h-5 text-blue-600 shrink-0" />
          <div>
            <p className="font-bold text-[#172033]">Assigned Relief Camp: {vol.shelter.shelter_name}</p>
            <p className="text-[#5B6475]">{vol.shelter.area} · Assignment Status: {vol.assignment_status}</p>
          </div>
        </div>
      )}

      {/* Scan Dynamic Camp QR to Check In */}
      <div className="bg-white rounded-2xl border border-[#D8DEE8] p-5 space-y-4">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <div>
            <h3 className="text-sm font-bold text-[#172033] flex items-center gap-1.5">
              <ScanLine className="w-4 h-4 text-blue-600" />
              Scan Camp QR to Check In
            </h3>
            <p className="text-xs text-[#5B6475]">
              Scan the dynamic 60-second QR code displayed at your assigned relief camp gate to verify and record your arrival.
            </p>
          </div>
          {cameraActive ? (
            <button type="button" onClick={stopCamera} className="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl bg-rose-50 text-rose-700 text-xs font-semibold cursor-pointer">
              <CameraOff className="w-3.5 h-3.5" /> Stop Camera
            </button>
          ) : (
            <button type="button" onClick={startCamera} className="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl bg-blue-50 text-blue-700 text-xs font-semibold cursor-pointer">
              <Camera className="w-3.5 h-3.5" /> Scan with Camera
            </button>
          )}
        </div>

        <div className={cameraActive ? 'block rounded-xl overflow-hidden bg-black' : 'hidden'}>
          <video ref={videoRef} className="w-full max-h-56 object-cover" muted playsInline />
          <canvas ref={canvasRef} className="hidden" />
        </div>

        <form
          onSubmit={(e) => {
            e.preventDefault();
            previewCampQrToken(campQrInput);
          }}
          className="flex flex-col sm:flex-row gap-2 text-xs"
        >
          <input
            value={campQrInput}
            onChange={(e) => setCampQrInput(e.target.value)}
            placeholder="Scanned or pasted Camp QR token (CQR-...)"
            className="flex-1 h-9 px-3 rounded-xl border border-[#D8DEE8]"
          />
          <button
            type="submit"
            disabled={scanLoading || !campQrInput.trim()}
            className="px-4 h-9 rounded-xl bg-slate-900 hover:bg-slate-800 disabled:opacity-50 text-white font-bold cursor-pointer"
          >
            {scanLoading ? 'Validating...' : 'Verify Camp QR'}
          </button>
        </form>

        {campPreview?.camp && (
          <div className="p-4 rounded-xl bg-emerald-50 border border-emerald-200 space-y-3 text-xs">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <div>
                <p className="font-bold text-emerald-950 text-sm">{campPreview.camp.shelter_name}</p>
                <p className="text-emerald-800">
                  {campPreview.camp.area} {campPreview.camp.address ? `· ${campPreview.camp.address}` : ''}
                  {campPreview.camp.organization_name ? ` · Org: ${campPreview.camp.organization_name}` : ''}
                </p>
              </div>
              <span className="px-2.5 py-1 rounded-full bg-white text-emerald-800 font-bold border border-emerald-200">
                QR expires in ~{campPreview.remaining_seconds}s
              </span>
            </div>
            <div className="flex flex-wrap gap-2">
              <button
                type="button"
                onClick={handleConfirmCampCheckIn}
                disabled={scanLoading}
                className="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold cursor-pointer"
              >
                <CheckCircle2 className="w-4 h-4" />
                Confirm Check-In at Camp
              </button>
              <button
                type="button"
                onClick={() => setCampPreview(null)}
                className="px-3 py-2 rounded-xl border border-emerald-300 text-emerald-900 font-semibold cursor-pointer"
              >
                Cancel
              </button>
            </div>
          </div>
        )}
      </div>

      {/* My Attendance & Duty Timings */}
      <div className="bg-white rounded-2xl border border-[#D8DEE8] p-5 space-y-4">
        <div className="flex items-center justify-between">
          <h3 className="text-sm font-bold text-[#172033] flex items-center gap-1.5">
            <Clock className="w-4 h-4 text-blue-600" />
            My Attendance &amp; Duty Timings
          </h3>
          {activeAtt && <StatusBadge status="in_progress" label={activeAtt.status_label} />}
        </div>

        {activeAtt && (
          <div className="grid grid-cols-2 sm:grid-cols-4 gap-3 p-3 rounded-xl bg-blue-50/70 border border-blue-200 text-xs">
            <div><p className="text-[#5B6475]">Camp Name</p><p className="font-bold text-[#172033]">{activeAtt.camp_name}</p></div>
            <div><p className="text-[#5B6475]">Check-In Time</p><p className="font-bold text-[#172033]">{new Date(activeAtt.check_in_at).toLocaleTimeString()}</p></div>
            <div><p className="text-[#5B6475]">Duty Start Time</p><p className="font-bold text-[#172033]">{activeAtt.duty_started_at ? new Date(activeAtt.duty_started_at).toLocaleTimeString() : 'Awaiting start'}</p></div>
            <div><p className="text-[#5B6475]">Status</p><p className="font-bold text-blue-700">{activeAtt.status_label}</p></div>
          </div>
        )}

        {history.length === 0 ? (
          <AdminEmptyState title="No verified attendance records yet" subtitle="Show your QR code or PIN to Camp Admin to record your arrival and duty timings." />
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full text-left text-xs">
              <thead className="bg-slate-50 border-b border-[#D8DEE8] text-[#5B6475] text-[10px] uppercase">
                <tr>
                  <th className="px-3 py-2.5">Camp Name</th>
                  <th className="px-3 py-2.5">Check-In Date</th>
                  <th className="px-3 py-2.5">Check-In Time</th>
                  <th className="px-3 py-2.5">Duty Start Time</th>
                  <th className="px-3 py-2.5">Check-Out Time</th>
                  <th className="px-3 py-2.5">Total Duty Duration</th>
                  <th className="px-3 py-2.5">Attendance Status</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {history.map((r) => (
                  <tr key={r.id}>
                    <td className="px-3 py-2.5 font-bold text-[#172033]">{r.camp_name}</td>
                    <td className="px-3 py-2.5">{r.attendance_date}</td>
                    <td className="px-3 py-2.5">{r.check_in_at ? new Date(r.check_in_at).toLocaleTimeString() : '—'}</td>
                    <td className="px-3 py-2.5">{r.duty_started_at ? new Date(r.duty_started_at).toLocaleTimeString() : '—'}</td>
                    <td className="px-3 py-2.5">{r.check_out_at ? new Date(r.check_out_at).toLocaleTimeString() : '—'}</td>
                    <td className="px-3 py-2.5 font-bold text-[#172033]">{r.duty_duration_formatted}</td>
                    <td className="px-3 py-2.5">
                      <StatusBadge status={r.status === 'checked_out' ? 'completed' : r.status === 'on_duty' ? 'in_progress' : 'assigned'} label={r.status_label} />
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>

      {/* Assigned Camp Tasks */}
      {data?.tasks?.length > 0 && (
        <div className="bg-white rounded-2xl border border-[#D8DEE8] p-5 space-y-3 text-xs">
          <h3 className="text-sm font-bold text-[#172033] flex items-center gap-1.5">
            <CheckCircle2 className="w-4 h-4 text-emerald-600" /> My Camp Tasks
          </h3>
          {data.tasks.map((t) => (
            <div key={t.id} className="p-3 rounded-xl bg-slate-50 flex justify-between items-center">
              <div>
                <p className="font-bold text-[#172033]">{t.title}</p>
                <p className="text-[#5B6475]">{t.camp_name} · {t.category}</p>
              </div>
              <StatusBadge status={t.status} />
            </div>
          ))}
        </div>
      )}
    </div>
  );
}

export default VolunteerDashboardView;
