import React, { useCallback, useEffect, useState } from 'react';
import { api } from '../../api';
import { StatusBadge } from '../StatusBadge';
import {
  Bell,
  CheckCircle2,
  Clock,
  FileText,
  HeartHandshake,
  Home,
  KeyRound,
  MapPin,
  Navigation,
  RefreshCw,
  Send,
  ShieldCheck,
  XCircle,
} from 'lucide-react';

export function VolunteerDashboardView({ activeSection = 'overview', setActiveSection, onUnreadCountChange }) {
  const [dashboard, setDashboard] = useState(null);
  const [notificationsData, setNotificationsData] = useState({ unread_count: 0, notifications: [] });
  const [loading, setLoading] = useState(true);
  const [busyAction, setBusyAction] = useState(null);
  const [error, setError] = useState(null);
  const [success, setSuccess] = useState(null);
  const [generatedPin, setGeneratedPin] = useState(null);

  const [reportForm, setReportForm] = useState({
    assignment_id: '',
    summary: '',
    people_assisted: 1,
    resources_used: '',
  });

  const refreshAll = useCallback(async (showSpinner = false) => {
    if (showSpinner) setLoading(true);
    try {
      const [dashRes, notifRes] = await Promise.all([
        api.volunteerDashboard(),
        api.volunteerNotifications(),
      ]);
      const dash = dashRes?.data || null;
      const notifPayload = notifRes?.data || { unread_count: 0, notifications: [] };
      setDashboard(dash);
      setNotificationsData(notifPayload);
      if (onUnreadCountChange) {
        onUnreadCountChange(notifPayload.unread_count ?? 0);
      }
      setError(null);
    } catch (err) {
      setError(err?.message || 'Unable to load volunteer dashboard.');
    } finally {
      setLoading(false);
    }
  }, [onUnreadCountChange]);

  useEffect(() => {
    let active = true;
    Promise.all([api.volunteerDashboard(), api.volunteerNotifications()])
      .then(([dashRes, notifRes]) => {
        if (!active) return;
        const dash = dashRes?.data || null;
        const notifPayload = notifRes?.data || { unread_count: 0, notifications: [] };
        setDashboard(dash);
        setNotificationsData(notifPayload);
        if (onUnreadCountChange) {
          onUnreadCountChange(notifPayload.unread_count ?? 0);
        }
      })
      .catch((err) => {
        if (active) setError(err?.message || 'Unable to load volunteer dashboard.');
      })
      .finally(() => {
        if (active) setLoading(false);
      });

    return () => {
      active = false;
    };
  }, [onUnreadCountChange]);

  const handleToggleAvailability = async () => {
    if (!dashboard?.volunteer) return;
    const nextAvailable = !dashboard.volunteer.is_available;
    setBusyAction('availability');
    setError(null);
    setSuccess(null);
    try {
      await api.volunteerUpdateAvailability({ is_available: nextAvailable });
      setSuccess(`Availability updated to ${nextAvailable ? 'Available' : 'Offline'}.`);
      await refreshAll(false);
    } catch (err) {
      setError(err?.message || 'Unable to update availability.');
    } finally {
      setBusyAction(null);
    }
  };

  const handleShareGps = () => {
    if (!navigator.geolocation) {
      setError('Browser geolocation is unavailable on this device.');
      return;
    }
    setBusyAction('gps');
    setError(null);
    setSuccess(null);
    navigator.geolocation.getCurrentPosition(
      async (pos) => {
        try {
          await api.volunteerUpdateLocation({
            latitude: Number(pos.coords.latitude.toFixed(6)),
            longitude: Number(pos.coords.longitude.toFixed(6)),
          });
          setSuccess('Current GPS location shared with your camp coordinator.');
          await refreshAll(false);
        } catch (err) {
          setError(err?.message || 'Failed to update GPS location.');
        } finally {
          setBusyAction(null);
        }
      },
      (geoErr) => {
        setBusyAction(null);
        setError(geoErr?.message || 'Unable to read GPS location.');
      },
      { enableHighAccuracy: true, timeout: 10000 }
    );
  };

  const handleRegeneratePin = async () => {
    setBusyAction('pin');
    setError(null);
    setSuccess(null);
    try {
      const res = await api.volunteerRegeneratePin();
      setGeneratedPin(res?.data || null);
      setSuccess('One-time 6-digit camp verification PIN generated (valid for 15 minutes).');
      await refreshAll(false);
    } catch (err) {
      setError(err?.message || 'Unable to generate verification PIN.');
    } finally {
      setBusyAction(null);
    }
  };

  const handleAssignmentAction = async (assignment, action) => {
    setBusyAction(`assign-${assignment.id}`);
    setError(null);
    setSuccess(null);
    try {
      if (action === 'accept') {
        await api.volunteerAcceptAssignment(assignment.id);
        setSuccess('Assignment accepted.');
      } else if (action === 'reject') {
        await api.volunteerRejectAssignment(assignment.id, 'Unavailable for dispatch.');
        setSuccess('Assignment declined.');
      } else if (action === 'start_duty') {
        await api.volunteerStartEmergencyDuty(assignment.id);
        setSuccess('Emergency duty started.');
      } else if (action === 'complete') {
        await api.volunteerUpdateAssignmentStatus(assignment.id, { status: 'completed' });
        setSuccess('Assignment marked completed.');
      }
      await refreshAll(false);
    } catch (err) {
      setError(err?.message || 'Unable to update assignment.');
    } finally {
      setBusyAction(null);
    }
  };

  const handleMarkNotificationRead = async (notificationId) => {
    try {
      const res = await api.volunteerMarkNotificationRead(notificationId);
      setNotificationsData((prev) => ({
        unread_count: res?.data?.unread_count ?? Math.max(0, prev.unread_count - 1),
        notifications: prev.notifications.map((n) =>
          n.id === notificationId ? { ...n, is_unread: false, read_at: new Date().toISOString() } : n
        ),
      }));
      if (onUnreadCountChange) {
        onUnreadCountChange(res?.data?.unread_count ?? 0);
      }
    } catch (err) {
      setError(err?.message || 'Unable to mark notification read.');
    }
  };

  const handleMarkAllRead = async () => {
    try {
      await api.volunteerMarkAllNotificationsRead();
      setNotificationsData((prev) => ({
        unread_count: 0,
        notifications: prev.notifications.map((n) => ({ ...n, is_unread: false })),
      }));
      if (onUnreadCountChange) onUnreadCountChange(0);
    } catch (err) {
      setError(err?.message || 'Unable to mark notifications read.');
    }
  };

  const handleSubmitReport = async (e) => {
    e.preventDefault();
    if (!reportForm.summary.trim()) return;
    setBusyAction('report');
    setError(null);
    setSuccess(null);
    try {
      await api.volunteerSubmitReport({
        assignment_id: reportForm.assignment_id ? Number(reportForm.assignment_id) : null,
        summary: reportForm.summary.trim(),
        people_assisted: Number(reportForm.people_assisted || 0),
        resources_used: reportForm.resources_used.trim() || null,
      });
      setSuccess('Field activity report submitted.');
      setReportForm({ assignment_id: '', summary: '', people_assisted: 1, resources_used: '' });
      await refreshAll(false);
    } catch (err) {
      setError(err?.message || 'Unable to submit field report.');
    } finally {
      setBusyAction(null);
    }
  };

  if (loading && !dashboard) {
    return (
      <div className="bg-white rounded-2xl border border-[#D8DEE8] p-10 text-center text-xs text-[#5B6475]">
        Loading your Volunteer Portal...
      </div>
    );
  }

  const vol = dashboard?.volunteer || {};
  const assignments = dashboard?.assignments || [];
  const tasks = dashboard?.tasks || [];
  const activeAttendance = dashboard?.active_attendance;
  const attendanceHistory = dashboard?.attendance_history || [];
  const pinStatus = dashboard?.pin_status || {};
  const notifications = notificationsData.notifications || [];

  return (
    <div className="space-y-6 text-xs">
      {/* Volunteer Hero Banner */}
      <div className="bg-white rounded-2xl border border-[#D8DEE8] p-5 shadow-xs flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div className="flex items-start gap-3">
          <div className="w-11 h-11 rounded-xl bg-teal-600 text-white flex items-center justify-center shrink-0">
            <HeartHandshake className="w-5 h-5" />
          </div>
          <div>
            <div className="flex flex-wrap items-center gap-2">
              <h1 className="text-lg font-extrabold text-[#172033]">{vol.name || 'Volunteer Portal'}</h1>
              {vol.volunteer_code && (
                <span className="px-2 py-0.5 rounded-full text-[11px] font-mono font-bold bg-blue-50 text-blue-700 border border-blue-200">
                  {vol.volunteer_code}
                </span>
              )}
              <StatusBadge status={vol.is_available ? 'available' : 'offline'} label={vol.is_available ? 'Available' : 'Offline'} />
            </div>
            <p className="text-[#5B6475] mt-1">
              {vol.organization?.name ? `${vol.organization.name}` : 'Unassigned Organization'} ·{' '}
              {vol.shelter?.shelter_name ? `Camp: ${vol.shelter.shelter_name}` : 'No camp assigned yet'}
              {vol.skills ? ` · Skills: ${vol.skills}` : ''}
            </p>
          </div>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          <button
            type="button"
            disabled={busyAction === 'availability'}
            onClick={handleToggleAvailability}
            className="px-3 py-2 rounded-xl border border-[#D8DEE8] bg-white hover:bg-slate-50 font-semibold text-[#172033] cursor-pointer"
          >
            {vol.is_available ? 'Go Offline' : 'Set Available'}
          </button>
          <button
            type="button"
            disabled={busyAction === 'gps'}
            onClick={handleShareGps}
            className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-semibold cursor-pointer"
          >
            <MapPin className="w-3.5 h-3.5" />
            <span>{busyAction === 'gps' ? 'Locating...' : 'Share Live GPS'}</span>
          </button>
          <button
            type="button"
            onClick={() => refreshAll(true)}
            className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-[#D8DEE8] bg-white hover:bg-slate-50 font-semibold cursor-pointer"
          >
            <RefreshCw className="w-3.5 h-3.5" />
            <span>Refresh</span>
          </button>
        </div>
      </div>

      {error && (
        <div className="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 flex justify-between items-center">
          <span>{error}</span>
          <button type="button" onClick={() => setError(null)} className="font-bold cursor-pointer">Dismiss</button>
        </div>
      )}
      {success && (
        <div className="p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 flex justify-between items-center">
          <span>{success}</span>
          <button type="button" onClick={() => setSuccess(null)} className="font-bold cursor-pointer">Dismiss</button>
        </div>
      )}

      {/* 1. OVERVIEW */}
      {activeSection === 'overview' && (
        <div className="space-y-5">
          <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
            <div className="bg-white rounded-2xl border border-[#D8DEE8] p-4">
              <p className="text-[#5B6475] font-semibold">Assigned Camp</p>
              <p className="text-sm font-bold text-[#172033] mt-1">{vol.shelter?.shelter_name || 'Unassigned'}</p>
              <p className="text-[11px] text-[#5B6475] mt-0.5">{vol.shelter?.area || vol.assigned_area || '—'}</p>
            </div>
            <div className="bg-white rounded-2xl border border-[#D8DEE8] p-4">
              <p className="text-[#5B6475] font-semibold">Emergency Assignments</p>
              <p className="text-2xl font-extrabold text-[#172033] mt-1">{assignments.length}</p>
              <button type="button" onClick={() => setActiveSection('assignments')} className="text-[11px] text-blue-700 font-semibold hover:underline cursor-pointer">
                View Assignments →
              </button>
            </div>
            <div className="bg-white rounded-2xl border border-[#D8DEE8] p-4">
              <p className="text-[#5B6475] font-semibold">Duty Notifications</p>
              <p className="text-2xl font-extrabold text-amber-600 mt-1">{notificationsData.unread_count ?? 0}</p>
              <button type="button" onClick={() => setActiveSection('notifications')} className="text-[11px] text-blue-700 font-semibold hover:underline cursor-pointer">
                View Alerts →
              </button>
            </div>
            <div className="bg-white rounded-2xl border border-[#D8DEE8] p-4">
              <p className="text-[#5B6475] font-semibold">Camp Tasks</p>
              <p className="text-2xl font-extrabold text-teal-700 mt-1">{tasks.length}</p>
              <button type="button" onClick={() => setActiveSection('attendance')} className="text-[11px] text-blue-700 font-semibold hover:underline cursor-pointer">
                Check PIN &amp; Attendance →
              </button>
            </div>
          </div>

          <div className="grid grid-cols-1 lg:grid-cols-2 gap-4">
            <div className="bg-white rounded-2xl border border-[#D8DEE8] p-5 space-y-3">
              <div className="flex items-center justify-between">
                <h2 className="text-sm font-bold text-[#172033] flex items-center gap-2">
                  <KeyRound className="w-4 h-4 text-blue-600" />
                  Camp Check-In PIN
                </h2>
                <button
                  type="button"
                  disabled={busyAction === 'pin'}
                  onClick={handleRegeneratePin}
                  className="px-3 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-700 text-white font-semibold cursor-pointer"
                >
                  {busyAction === 'pin' ? 'Generating...' : 'Generate 6-Digit PIN'}
                </button>
              </div>
              {generatedPin?.pin ? (
                <div className="p-3.5 rounded-xl bg-blue-50 border border-blue-200 flex items-center justify-between">
                  <div>
                    <p className="text-[11px] text-blue-800 font-semibold">Show this PIN to your Camp Admin:</p>
                    <p className="text-2xl font-mono font-extrabold tracking-widest text-blue-900 mt-1">{generatedPin.pin}</p>
                  </div>
                  <ShieldCheck className="w-7 h-7 text-blue-600" />
                </div>
              ) : (
                <p className="text-[#5B6475]">
                  {pinStatus.has_active_pin
                    ? 'An active verification PIN is currently valid. Regenerate anytime if needed.'
                    : 'Generate a 6-digit one-time PIN when arriving at your relief camp.'}
                </p>
              )}
            </div>

            <div className="bg-white rounded-2xl border border-[#D8DEE8] p-5 space-y-3">
              <h2 className="text-sm font-bold text-[#172033] flex items-center gap-2">
                <Home className="w-4 h-4 text-emerald-600" />
                Active Camp Attendance
              </h2>
              {activeAttendance ? (
                <div className="p-3 rounded-xl bg-emerald-50 border border-emerald-200 space-y-2">
                  <div className="flex justify-between font-bold text-emerald-900">
                    <span>{activeAttendance.camp_name || 'Assigned Camp'}</span>
                    <span>{activeAttendance.status_label || activeAttendance.status}</span>
                  </div>
                  <div className="flex gap-2">
                    {activeAttendance.status === 'checked_in' && (
                      <button
                        type="button"
                        onClick={() => api.volunteerAttendanceStartDuty().then(() => refreshAll(false)).catch((e) => setError(e.message))}
                        className="px-3 py-1.5 rounded-lg bg-emerald-600 text-white font-semibold cursor-pointer"
                      >
                        Start Camp Duty
                      </button>
                    )}
                    <button
                      type="button"
                      onClick={() => api.volunteerAttendanceCheckOut().then(() => refreshAll(false)).catch((e) => setError(e.message))}
                      className="px-3 py-1.5 rounded-lg bg-slate-700 text-white font-semibold cursor-pointer"
                    >
                      Check Out
                    </button>
                  </div>
                </div>
              ) : (
                <p className="text-[#5B6475]">Not currently checked into a camp shift.</p>
              )}
            </div>
          </div>
        </div>
      )}

      {/* 2. ASSIGNMENTS & SOS DISPATCHES */}
      {activeSection === 'assignments' && (
        <div className="bg-white rounded-2xl border border-[#D8DEE8] p-5 space-y-4">
          <h2 className="text-sm font-bold text-[#172033]">My SOS &amp; Camp Assignments ({assignments.length})</h2>
          {assignments.length === 0 ? (
            <p className="text-[#5B6475] py-4">No assignments yet.</p>
          ) : (
            <div className="space-y-3">
              {assignments.map((a) => {
                const sos = a.emergency_request;
                const isBusy = busyAction === `assign-${a.id}`;
                return (
                  <div key={a.id} className="p-4 rounded-xl border border-[#D8DEE8] space-y-2">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                      <div>
                        <p className="font-bold text-[#172033]">
                          {sos ? `${sos.request_number || sos.tracking_code} — ${sos.emergency_type || sos.request_type}` : a.shelter?.shelter_name || `Assignment #${a.id}`}
                        </p>
                        <p className="text-[#5B6475]">
                          {sos?.location_name || a.shelter?.area || 'Assigned Operation'}
                          {a.notes ? ` · ${a.notes}` : ''}
                        </p>
                      </div>
                      <StatusBadge status={a.status} />
                    </div>

                    {sos?.latitude != null && sos?.longitude != null && (
                      <a
                        href={`https://www.google.com/maps/dir/?api=1&destination=${sos.latitude},${sos.longitude}`}
                        target="_blank"
                        rel="noreferrer"
                        className="inline-flex items-center gap-1 text-blue-700 font-semibold hover:underline"
                      >
                        <Navigation className="w-3.5 h-3.5" />
                        <span>Navigate to Affected Location ({sos.latitude}, {sos.longitude})</span>
                      </a>
                    )}

                    <div className="flex flex-wrap gap-2 pt-1">
                      {a.status === 'assigned' && (
                        <>
                          <button
                            type="button"
                            disabled={isBusy}
                            onClick={() => handleAssignmentAction(a, 'accept')}
                            className="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-blue-600 text-white font-semibold cursor-pointer"
                          >
                            <CheckCircle2 className="w-3.5 h-3.5" /> Accept
                          </button>
                          <button
                            type="button"
                            disabled={isBusy}
                            onClick={() => handleAssignmentAction(a, 'reject')}
                            className="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-rose-50 text-rose-700 border border-rose-200 font-semibold cursor-pointer"
                          >
                            <XCircle className="w-3.5 h-3.5" /> Decline
                          </button>
                        </>
                      )}
                      {a.status === 'accepted' && a.assignment_type === 'emergency_request' && (
                        <button
                          type="button"
                          disabled={isBusy}
                          onClick={() => handleAssignmentAction(a, 'start_duty')}
                          className="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-indigo-600 text-white font-semibold cursor-pointer"
                        >
                          <Clock className="w-3.5 h-3.5" /> Start Emergency Duty
                        </button>
                      )}
                      {(a.status === 'in_progress' || a.status === 'accepted') && (
                        <button
                          type="button"
                          disabled={isBusy}
                          onClick={() => handleAssignmentAction(a, 'complete')}
                          className="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-emerald-600 text-white font-semibold cursor-pointer"
                        >
                          <CheckCircle2 className="w-3.5 h-3.5" /> Mark Completed
                        </button>
                      )}
                    </div>
                  </div>
                );
              })}
            </div>
          )}
        </div>
      )}

      {/* 3. DUTY NOTIFICATIONS */}
      {activeSection === 'notifications' && (
        <div className="bg-white rounded-2xl border border-[#D8DEE8] p-5 space-y-4">
          <div className="flex items-center justify-between">
            <h2 className="text-sm font-bold text-[#172033] flex items-center gap-2">
              <Bell className="w-4 h-4 text-amber-600" />
              Duty Notifications ({notificationsData.unread_count ?? 0} unread)
            </h2>
            {notifications.length > 0 && (
              <button type="button" onClick={handleMarkAllRead} className="text-blue-700 font-semibold hover:underline cursor-pointer">
                Mark All Read
              </button>
            )}
          </div>
          {notifications.length === 0 ? (
            <p className="text-[#5B6475] py-4">No duty notifications received yet.</p>
          ) : (
            <div className="space-y-2.5">
              {notifications.map((n) => (
                <div key={n.id} className={`p-3.5 rounded-xl border ${n.is_unread ? 'bg-amber-50/70 border-amber-200' : 'bg-slate-50 border-[#D8DEE8]'}`}>
                  <div className="flex justify-between gap-2">
                    <div>
                      <p className="font-bold text-[#172033]">{n.tracking_code || n.title || 'Duty Assignment'}</p>
                      <p className="text-[#5B6475]">{n.location_name || n.message || n.camp_name}</p>
                    </div>
                    {n.is_unread && (
                      <button type="button" onClick={() => handleMarkNotificationRead(n.id)} className="text-blue-700 font-semibold hover:underline cursor-pointer">
                        Mark Read
                      </button>
                    )}
                  </div>
                </div>
              ))}
            </div>
          )}
        </div>
      )}

      {/* 4. PIN & ATTENDANCE */}
      {activeSection === 'attendance' && (
        <div className="space-y-4">
          <div className="bg-white rounded-2xl border border-[#D8DEE8] p-5 space-y-3">
            <div className="flex items-center justify-between">
              <h2 className="text-sm font-bold text-[#172033]">Attendance &amp; Verification PIN</h2>
              <button
                type="button"
                disabled={busyAction === 'pin'}
                onClick={handleRegeneratePin}
                className="px-3 py-1.5 rounded-lg bg-blue-600 text-white font-semibold cursor-pointer"
              >
                {busyAction === 'pin' ? 'Generating...' : 'Generate New PIN'}
              </button>
            </div>
            {generatedPin?.pin && (
              <p className="text-xl font-mono font-extrabold text-blue-700">Active PIN: {generatedPin.pin}</p>
            )}
            <div className="space-y-2 pt-2">
              {attendanceHistory.length === 0 ? (
                <p className="text-[#5B6475]">No camp attendance logs yet.</p>
              ) : (
                attendanceHistory.map((att) => (
                  <div key={att.id} className="p-3 rounded-xl bg-slate-50 border border-[#D8DEE8] flex justify-between">
                    <span>{att.camp_name || `Camp #${att.shelter_id}`} · {att.check_in_at ? new Date(att.check_in_at).toLocaleString() : '—'}</span>
                    <StatusBadge status={att.status} label={att.status_label || att.status} />
                  </div>
                ))
              )}
            </div>
          </div>

          <div className="bg-white rounded-2xl border border-[#D8DEE8] p-5 space-y-3">
            <h2 className="text-sm font-bold text-[#172033]">Assigned Camp Tasks ({tasks.length})</h2>
            {tasks.length === 0 ? (
              <p className="text-[#5B6475]">No camp tasks assigned.</p>
            ) : (
              tasks.map((t) => (
                <div key={t.id} className="p-3 rounded-xl bg-slate-50 border border-[#D8DEE8] flex justify-between">
                  <div>
                    <p className="font-bold text-[#172033]">{t.title}</p>
                    <p className="text-[#5B6475]">{t.camp_name} · Priority: {t.priority}</p>
                  </div>
                  <StatusBadge status={t.status} />
                </div>
              ))
            )}
          </div>
        </div>
      )}

      {/* 5. FIELD REPORTS */}
      {activeSection === 'reports' && (
        <form onSubmit={handleSubmitReport} className="bg-white rounded-2xl border border-[#D8DEE8] p-5 space-y-3">
          <h2 className="text-sm font-bold text-[#172033] flex items-center gap-2">
            <FileText className="w-4 h-4 text-blue-600" />
            Submit Field Activity Report
          </h2>
          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <select
              value={reportForm.assignment_id}
              onChange={(e) => setReportForm((prev) => ({ ...prev, assignment_id: e.target.value }))}
              className="h-9 px-3 rounded-xl border border-[#D8DEE8] bg-white"
            >
              <option value="">Optional Assignment Reference...</option>
              {assignments.map((a) => (
                <option key={a.id} value={a.id}>
                  #{a.id} — {a.emergency_request?.request_number || a.shelter?.shelter_name || a.assignment_type}
                </option>
              ))}
            </select>
            <input
              type="number"
              min={0}
              value={reportForm.people_assisted}
              onChange={(e) => setReportForm((prev) => ({ ...prev, people_assisted: e.target.value }))}
              placeholder="People Assisted"
              className="h-9 px-3 rounded-xl border border-[#D8DEE8]"
            />
          </div>
          <input
            value={reportForm.resources_used}
            onChange={(e) => setReportForm((prev) => ({ ...prev, resources_used: e.target.value }))}
            placeholder="Resources used (e.g., 10 water packs, 2 first aid kits)"
            className="w-full h-9 px-3 rounded-xl border border-[#D8DEE8]"
          />
          <textarea
            required
            rows={3}
            value={reportForm.summary}
            onChange={(e) => setReportForm((prev) => ({ ...prev, summary: e.target.value }))}
            placeholder="Field activity summary..."
            className="w-full p-3 rounded-xl border border-[#D8DEE8]"
          />
          <button
            type="submit"
            disabled={busyAction === 'report'}
            className="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-semibold cursor-pointer"
          >
            <Send className="w-3.5 h-3.5" />
            <span>{busyAction === 'report' ? 'Submitting...' : 'Submit Activity Report'}</span>
          </button>
        </form>
      )}
    </div>
  );
}

export default VolunteerDashboardView;
