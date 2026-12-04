import React, { useEffect, useState, useCallback } from 'react';
import QRCode from 'qrcode';
import { QrCode, KeyRound, CheckCircle2, Play, LogOut, ShieldCheck, RefreshCw, Timer } from 'lucide-react';
import { api } from '../../api';
import { StatusBadge } from '../StatusBadge';
import { AdminLoadingState, AdminEmptyState, AdminBanner } from '../admin/AdminUi';

export function CampQrPinVerificationSection() {
  const [mode, setMode] = useState('qr');
  const [qrTokenInput, setQrTokenInput] = useState('');
  const [volIdInput, setVolIdInput] = useState('');
  const [pinInput, setPinInput] = useState('');
  const [verifiedData, setVerifiedData] = useState(null);

  const [campQr, setCampQr] = useState(null);
  const [campQrDataUrl, setCampQrDataUrl] = useState('');
  const [campQrSecondsLeft, setCampQrSecondsLeft] = useState(0);
  const [campQrLoading, setCampQrLoading] = useState(false);

  const [attendance, setAttendance] = useState({
    active_check_ins: [],
    on_duty_count: 0,
    checked_in_count: 0,
    latest_verified_scan: null,
    history: [],
  });
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState(null);
  const [success, setSuccess] = useState(null);

  const generateCampGateQr = useCallback(async () => {
    setCampQrLoading(true);
    try {
      const res = await api.campAdminGenerateQr();
      const url = await QRCode.toDataURL(res.qr_token, { width: 220, margin: 2 });
      setCampQr(res);
      setCampQrDataUrl(url);
      setCampQrSecondsLeft(res.ttl_seconds || 60);
    } catch (err) {
      setError(err.message || 'Failed to generate dynamic Camp QR.');
    } finally {
      setCampQrLoading(false);
    }
  }, []);

  const loadAttendance = useCallback(async (silent = false) => {
    if (silent) {
      setRefreshing(true);
    } else {
      setLoading(true);
    }
    try {
      const res = await api.campAdminAttendance();
      setAttendance(res);
    } catch (err) {
      if (!silent) {
        setError(err.message || 'Failed to load camp attendance.');
      }
    } finally {
      setLoading(false);
      setRefreshing(false);
    }
  }, []);

  useEffect(() => {
    loadAttendance();
    generateCampGateQr();

    const poll = setInterval(() => {
      loadAttendance(true);
    }, 8000);

    return () => clearInterval(poll);
  }, [loadAttendance, generateCampGateQr]);

  useEffect(() => {
    if (!campQr?.expires_at) return undefined;
    const expiresMs = new Date(campQr.expires_at).getTime();

    const timer = setInterval(() => {
      const remaining = Math.max(0, Math.ceil((expiresMs - Date.now()) / 1000));
      setCampQrSecondsLeft(remaining);
      if (remaining === 0) {
        clearInterval(timer);
        generateCampGateQr();
      }
    }, 1000);

    return () => clearInterval(timer);
  }, [campQr, generateCampGateQr]);

  const verifyQrToken = async (token) => {
    setError(null);
    setSuccess(null);
    try {
      const res = await api.campAdminVerifyIdentity({ method: 'qr', qr_token: token.trim() });
      setVerifiedData(res);
      setSuccess(res.message);
    } catch (err) {
      setVerifiedData(null);
      setError(err.message || 'QR verification failed.');
    }
  };

  const handlePinVerify = async (e) => {
    e.preventDefault();
    setError(null);
    setSuccess(null);
    try {
      const res = await api.campAdminVerifyIdentity({
        method: 'pin',
        volunteer_identifier: volIdInput.trim(),
        pin: pinInput.trim(),
      });
      setVerifiedData(res);
      setSuccess(res.message);
      setPinInput('');
    } catch (err) {
      setVerifiedData(null);
      setError(err.message || 'PIN verification failed.');
    }
  };

  const handleConfirmCheckIn = async (startDuty = false) => {
    if (!verifiedData?.volunteer) return;
    setError(null);
    setSuccess(null);
    try {
      const res = await api.campAdminCheckIn({
        volunteer_id: verifiedData.volunteer.volunteer_id,
        verification_method: verifiedData.verification_method,
        start_duty: startDuty,
      });
      setSuccess(res.message);
      setVerifiedData(null);
      setQrTokenInput('');
      await loadAttendance(true);
    } catch (err) {
      setError(err.message || 'Check-in failed.');
    }
  };

  const handleStartDuty = async (id) => {
    setError(null);
    setSuccess(null);
    try {
      const res = await api.campAdminStartDuty(id);
      setSuccess(res.message);
      await loadAttendance(true);
    } catch (err) {
      setError(err.message || 'Unable to start duty.');
    }
  };

  const handleCheckOut = async (id) => {
    setError(null);
    setSuccess(null);
    try {
      const res = await api.campAdminCheckOut(id);
      setSuccess(res.message);
      await loadAttendance(true);
    } catch (err) {
      setError(err.message || 'Unable to check out.');
    }
  };

  return (
    <div className="space-y-6">
      <div>
        <h2 className="text-lg font-bold text-[#172033]">Volunteer QR &amp; PIN Verification &amp; Attendance</h2>
        <p className="text-xs text-[#5B6475]">Verify volunteer arrival using their QR token or expiring 6-digit PIN, confirm check-in, and record duty start and check-out timings.</p>
      </div>

      <AdminBanner error={error} success={success} onDismiss={() => { setError(null); setSuccess(null); }} />

      {/* Dynamic 60-Second Camp Gate QR */}
      <div className="bg-white rounded-2xl border border-[#D8DEE8] p-5 flex flex-col md:flex-row items-center justify-between gap-5">
        <div className="flex flex-col sm:flex-row items-center gap-5">
          <div className="p-3 rounded-2xl border border-[#D8DEE8] bg-slate-50 shrink-0 relative">
            {campQrDataUrl ? (
              <img src={campQrDataUrl} alt="Dynamic Camp Gate QR" className="w-40 h-40 rounded-lg" />
            ) : (
              <QrCode className="w-36 h-36 text-slate-300" />
            )}
          </div>
          <div className="space-y-2 text-xs max-w-xl">
            <div className="flex flex-wrap items-center gap-2">
              <span className="inline-flex items-center gap-1.5 text-sm font-bold text-[#172033]">
                <QrCode className="w-4 h-4 text-blue-600" />
                Dynamic Camp Gate QR (60s Validity)
              </span>
              <span
                className={`inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full font-bold ${
                  campQrSecondsLeft <= 10
                    ? 'bg-rose-100 text-rose-800'
                    : 'bg-emerald-100 text-emerald-800'
                }`}
              >
                <Timer className="w-3.5 h-3.5" />
                Expires in {campQrSecondsLeft}s
              </span>
            </div>
            <p className="text-[#5B6475]">
              Display this QR at the camp gate. Multiple authorized volunteers can scan it within the 60-second window (once per volunteer). A new cryptographic QR is automatically generated upon expiry.
            </p>
            {campQr?.qr_token && (
              <div className="p-2 rounded-lg bg-slate-100 font-mono text-[11px] break-all select-all text-[#172033]">
                {campQr.qr_token}
              </div>
            )}
          </div>
        </div>

        <button
          type="button"
          onClick={generateCampGateQr}
          disabled={campQrLoading}
          className="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 disabled:opacity-60 text-white text-xs font-bold shrink-0 cursor-pointer"
        >
          <RefreshCw className={`w-3.5 h-3.5 ${campQrLoading ? 'animate-spin' : ''}`} />
          Regenerate Camp QR
        </button>
      </div>

      <div className="grid grid-cols-1 lg:grid-cols-2 gap-4">
        {/* Left: Verification Card */}
        <div className="bg-white rounded-2xl border border-[#D8DEE8] p-5 space-y-4">
          <div className="flex gap-2">
            <button
              type="button"
              onClick={() => setMode('qr')}
              className={`flex-1 inline-flex items-center justify-center gap-1.5 py-2 rounded-xl text-xs font-bold cursor-pointer ${
                mode === 'qr' ? 'bg-blue-600 text-white' : 'bg-slate-100 text-[#5B6475]'
              }`}
            >
              <QrCode className="w-4 h-4" />
              QR Token Verification
            </button>
            <button
              type="button"
              onClick={() => setMode('pin')}
              className={`flex-1 inline-flex items-center justify-center gap-1.5 py-2 rounded-xl text-xs font-bold cursor-pointer ${
                mode === 'pin' ? 'bg-blue-600 text-white' : 'bg-slate-100 text-[#5B6475]'
              }`}
            >
              <KeyRound className="w-4 h-4" />
              PIN Verification
            </button>
          </div>

          {mode === 'qr' ? (
            <div className="space-y-3 text-xs">
              <p className="text-[#5B6475]">
                Enter or paste the volunteer&apos;s verification QR token (`VQR-...`) to confirm their camp arrival.
              </p>

              <div className="flex gap-2">
                <input
                  value={qrTokenInput}
                  onChange={(e) => setQrTokenInput(e.target.value)}
                  placeholder="Paste volunteer QR token (e.g. VQR-...)"
                  className="flex-1 h-9 px-3 rounded-xl border border-[#D8DEE8]"
                />
                <button
                  type="button"
                  onClick={() => verifyQrToken(qrTokenInput)}
                  disabled={!qrTokenInput.trim()}
                  className="px-4 py-2 rounded-xl bg-blue-600 text-white font-bold hover:bg-blue-700 disabled:opacity-50 cursor-pointer"
                >
                  Verify QR
                </button>
              </div>
            </div>
          ) : (
            <form onSubmit={handlePinVerify} className="space-y-3 text-xs">
              <div>
                <label className="font-semibold text-[#172033] block mb-1">Volunteer ID / Code</label>
                <input
                  required
                  value={volIdInput}
                  onChange={(e) => setVolIdInput(e.target.value)}
                  placeholder="e.g., 1 or VOL-2026-0001"
                  className="w-full h-9 px-3 rounded-xl border border-[#D8DEE8]"
                />
              </div>
              <div>
                <label className="font-semibold text-[#172033] block mb-1">6-Digit One-Time PIN</label>
                <input
                  required
                  maxLength={6}
                  value={pinInput}
                  onChange={(e) => setPinInput(e.target.value)}
                  placeholder="6-digit PIN from Volunteer Dashboard"
                  className="w-full h-9 px-3 rounded-xl border border-[#D8DEE8] tracking-widest font-mono"
                />
              </div>
              <button type="submit" className="w-full py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-bold cursor-pointer">
                Verify Volunteer PIN
              </button>
            </form>
          )}
        </div>

        {/* Right: Verified Volunteer & Confirm Check-In */}
        <div className="bg-white rounded-2xl border border-[#D8DEE8] p-5 flex flex-col justify-between">
          {verifiedData?.volunteer ? (
            <div className="space-y-3 text-xs">
              <div className="flex items-center gap-2 text-emerald-700 font-bold">
                <ShieldCheck className="w-5 h-5" />
                Authorized Volunteer Identity Verified ({verifiedData.verification_method.toUpperCase()})
              </div>
              <div className="grid grid-cols-2 gap-2 p-3 rounded-xl bg-slate-50 border border-[#D8DEE8]">
                <p><strong>ID:</strong> {verifiedData.volunteer.volunteer_code}</p>
                <p><strong>Name:</strong> {verifiedData.volunteer.name}</p>
                <p><strong>Organization:</strong> {verifiedData.volunteer.organization}</p>
                <p><strong>Camp:</strong> {verifiedData.volunteer.assigned_camp}</p>
                <p><strong>Status:</strong> {verifiedData.volunteer.assignment_status}</p>
                <p><strong>Available:</strong> {verifiedData.volunteer.is_available ? 'Yes' : 'Busy / Assigned'}</p>
              </div>
              {verifiedData.active_attendance ? (
                <p className="p-2.5 rounded-xl bg-amber-50 text-amber-800 border border-amber-200 font-semibold">
                  Already checked in ({verifiedData.active_attendance.status_label}). End active duty shift first.
                </p>
              ) : (
                <div className="flex flex-col sm:flex-row gap-2">
                  <button
                    type="button"
                    onClick={() => handleConfirmCheckIn(true)}
                    className="flex-1 inline-flex items-center justify-center gap-1.5 py-2.5 px-3 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold cursor-pointer"
                  >
                    <Play className="w-4 h-4" />
                    Start Duty (Check-In)
                  </button>
                  <button
                    type="button"
                    onClick={() => handleConfirmCheckIn(false)}
                    className="flex-1 inline-flex items-center justify-center gap-1.5 py-2.5 px-3 rounded-xl border border-emerald-600 text-emerald-700 hover:bg-emerald-50 font-bold cursor-pointer"
                  >
                    <CheckCircle2 className="w-4 h-4" />
                    Check-In Only
                  </button>
                </div>
              )}
            </div>
          ) : attendance.latest_verified_scan ? (
            <div className="space-y-3 text-xs">
              <div className="flex items-center justify-between gap-2">
                <span className="inline-flex items-center gap-1.5 text-blue-700 font-bold">
                  <ShieldCheck className="w-4 h-4" />
                  Latest Verified Camp Arrival
                </span>
                <StatusBadge
                  status={attendance.latest_verified_scan.status === 'on_duty' ? 'in_progress' : 'assigned'}
                  label={attendance.latest_verified_scan.status_label}
                />
              </div>
              <div className="grid grid-cols-2 gap-2 p-3 rounded-xl bg-slate-50 border border-[#D8DEE8]">
                <p><strong>Volunteer:</strong> {attendance.latest_verified_scan.volunteer_name}</p>
                <p><strong>ID:</strong> {attendance.latest_verified_scan.volunteer_code}</p>
                <p><strong>Organization:</strong> {attendance.latest_verified_scan.organization_name}</p>
                <p><strong>Verification:</strong> {attendance.latest_verified_scan.verification_label || attendance.latest_verified_scan.verification_method?.toUpperCase()}</p>
                <p><strong>Check-In:</strong> {attendance.latest_verified_scan.check_in_at ? new Date(attendance.latest_verified_scan.check_in_at).toLocaleTimeString() : '—'}</p>
                <p><strong>Elapsed:</strong> {attendance.latest_verified_scan.elapsed_formatted || '0m'}</p>
              </div>
              <p className="text-[11px] text-[#5B6475]">
                Or enter a volunteer&apos;s `VQR-...` token / 6-digit PIN on the left to verify another arrival.
              </p>
            </div>
          ) : (
            <div className="h-full flex flex-col items-center justify-center text-center py-6">
              <ShieldCheck className="w-8 h-8 text-slate-300 mb-2" />
              <p className="text-sm font-bold text-[#172033]">Awaiting Verification</p>
              <p className="text-xs text-[#5B6475] mt-1">Have volunteers scan the 60s Camp Gate QR on Android, or enter their QR token / 6-digit PIN here.</p>
            </div>
          )}
        </div>
      </div>

      {/* Currently Checked In / On Duty */}
      <div className="bg-white rounded-2xl border border-[#D8DEE8] p-5 space-y-3">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <div className="flex flex-wrap items-center gap-2">
            <h3 className="text-sm font-bold text-[#172033]">
              Active Camp Check-Ins ({attendance.active_check_ins?.length || 0})
            </h3>
            <span className="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[11px] font-bold">
              On Duty: {attendance.on_duty_count ?? attendance.active_check_ins?.filter((a) => a.status === 'on_duty').length ?? 0}
            </span>
            <span className="px-2 py-0.5 rounded-full bg-blue-100 text-blue-800 text-[11px] font-bold">
              Checked In: {attendance.checked_in_count ?? attendance.active_check_ins?.filter((a) => a.status === 'checked_in').length ?? 0}
            </span>
          </div>
          <button
            type="button"
            onClick={() => loadAttendance(true)}
            disabled={refreshing}
            className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg border border-[#D8DEE8] text-xs font-semibold text-[#5B6475] hover:bg-slate-50 cursor-pointer"
          >
            <RefreshCw className={`w-3.5 h-3.5 ${refreshing ? 'animate-spin' : ''}`} />
            Refresh
          </button>
        </div>
        {loading ? (
          <AdminLoadingState />
        ) : attendance.active_check_ins?.length === 0 ? (
          <p className="text-xs text-[#5B6475]">No volunteers currently checked in or on duty at this camp.</p>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full text-left text-xs">
              <thead className="bg-slate-50 border-b border-[#D8DEE8] text-[#5B6475] text-[10px] uppercase">
                <tr>
                  <th className="px-3 py-2.5">Volunteer</th>
                  <th className="px-3 py-2.5">Verification</th>
                  <th className="px-3 py-2.5">Check-In Time</th>
                  <th className="px-3 py-2.5">Duty Start Time</th>
                  <th className="px-3 py-2.5">Elapsed</th>
                  <th className="px-3 py-2.5">Status</th>
                  <th className="px-3 py-2.5 text-right">Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {attendance.active_check_ins.map((a) => (
                  <tr key={a.id}>
                    <td className="px-3 py-2.5">
                      <p className="font-bold text-[#172033]">{a.volunteer_name} ({a.volunteer_code})</p>
                      <p className="text-[11px] text-[#5B6475]">{a.organization_name || 'Assigned Volunteer'}</p>
                    </td>
                    <td className="px-3 py-2.5 font-semibold text-[#172033]">
                      {a.verification_label || a.verification_method?.toUpperCase()}
                    </td>
                    <td className="px-3 py-2.5">{a.check_in_at ? new Date(a.check_in_at).toLocaleString() : '—'}</td>
                    <td className="px-3 py-2.5">{a.duty_started_at ? new Date(a.duty_started_at).toLocaleString() : 'Awaiting Start Duty'}</td>
                    <td className="px-3 py-2.5 font-semibold text-[#172033]">{a.elapsed_formatted || '0m'}</td>
                    <td className="px-3 py-2.5"><StatusBadge status={a.status === 'on_duty' ? 'in_progress' : 'assigned'} label={a.status_label} /></td>
                    <td className="px-3 py-2.5 text-right space-x-1.5 whitespace-nowrap">
                      {a.status === 'checked_in' && (
                        <button
                          type="button"
                          onClick={() => handleStartDuty(a.id)}
                          className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-blue-600 text-white font-semibold hover:bg-blue-700 cursor-pointer"
                        >
                          <Play className="w-3 h-3" /> Start Duty
                        </button>
                      )}
                      <button
                        type="button"
                        onClick={() => handleCheckOut(a.id)}
                        className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-rose-600 text-white font-semibold hover:bg-rose-700 cursor-pointer"
                      >
                        <LogOut className="w-3 h-3" /> End Duty (Check-Out)
                      </button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>

      {/* Attendance History */}
      <div className="bg-white rounded-2xl border border-[#D8DEE8] p-5 space-y-3">
        <h3 className="text-sm font-bold text-[#172033]">Camp Attendance History</h3>
        {attendance.history?.length === 0 ? (
          <AdminEmptyState title="No attendance history yet" subtitle="Verified volunteer check-ins and duty logs will appear here." />
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full text-left text-xs">
              <thead className="bg-slate-50 border-b border-[#D8DEE8] text-[#5B6475] text-[10px] uppercase">
                <tr>
                  <th className="px-3 py-2.5">Volunteer</th>
                  <th className="px-3 py-2.5">Method</th>
                  <th className="px-3 py-2.5">Date</th>
                  <th className="px-3 py-2.5">Check-In</th>
                  <th className="px-3 py-2.5">Duty Start</th>
                  <th className="px-3 py-2.5">Check-Out</th>
                  <th className="px-3 py-2.5">Total Duty Duration</th>
                  <th className="px-3 py-2.5">Status</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {attendance.history.map((a) => (
                  <tr key={a.id}>
                    <td className="px-3 py-2.5 font-semibold text-[#172033]">{a.volunteer_name} ({a.volunteer_code})</td>
                    <td className="px-3 py-2.5 uppercase font-semibold text-[11px]">{a.verification_method}</td>
                    <td className="px-3 py-2.5">{a.attendance_date}</td>
                    <td className="px-3 py-2.5">{a.check_in_at ? new Date(a.check_in_at).toLocaleTimeString() : '—'}</td>
                    <td className="px-3 py-2.5">{a.duty_started_at ? new Date(a.duty_started_at).toLocaleTimeString() : '—'}</td>
                    <td className="px-3 py-2.5">{a.check_out_at ? new Date(a.check_out_at).toLocaleTimeString() : '—'}</td>
                    <td className="px-3 py-2.5 font-bold text-[#172033]">{a.duty_duration_formatted}</td>
                    <td className="px-3 py-2.5"><StatusBadge status={a.status === 'checked_out' ? 'completed' : 'in_progress'} label={a.status_label} /></td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>
    </div>
  );
}
