import React, { useEffect, useState, useCallback, useRef } from 'react';
import { api } from '../../api';
import { StatusBadge } from '../StatusBadge';
import { AdminLoadingState, AdminEmptyState, AdminBanner } from '../admin/AdminUi';
import { CampMapView } from './CampMapView';
import { CampPinVerificationSection } from './CampPinVerificationSection';
import { CampVolunteerDetailPanel } from './CampVolunteerDetailPanel';
import { NearbyVolunteerBadges } from '../shared/NearbyVolunteerBadges';
import { ResourceCollectionSummary } from '../shared/ResourceCollectionSummary';
import { SimulationMapPanel } from '../shared/SimulationMapPanel';
import { Home, Users, UserCheck, Package, AlertTriangle, RefreshCw, Plus, Send, Activity, ArrowUpRight, Bell, MapPin, Check, Clock, Navigation, Eye, History } from 'lucide-react';

const TERMINAL_SOS_STATUSES = ['resolved', 'fulfilled', 'completed', 'rejected', 'cancelled'];
const ACTIVE_RESCUE_STATUSES = ['assigned', 'accepted', 'in_progress'];

export function CampAdminDashboardView({ activeSection = 'overview', setActiveSection, onUnreadCountChange }) {
  const [overview, setOverview] = useState(null);
  const [campInfo, setCampInfo] = useState(null);
  const [occupancyData, setOccupancyData] = useState(null);
  const [volunteersData, setVolunteersData] = useState(null);
  const [resourcesData, setResourcesData] = useState(null);
  const [supplyData, setSupplyData] = useState(null);
  const [sosData, setSosData] = useState(null);
  const [mapCache, setMapCache] = useState(null);
  const [activities, setActivities] = useState(null);
  const [notificationsData, setNotificationsData] = useState({ unread_count: 0, notifications: [] });
  const [focusedSosId, setFocusedSosId] = useState(null);
  const [sosStatusEdits, setSosStatusEdits] = useState({});
  const [nearbyBySos, setNearbyBySos] = useState({});
  const [nearbyParams, setNearbyParams] = useState({ radius_km: '50', freshness_minutes: '30' });
  const [assigningSosVol, setAssigningSosVol] = useState({});
  const [selectedVolBySos, setSelectedVolBySos] = useState({});
  const [selectedCatBySos, setSelectedCatBySos] = useState({});
  const [assignmentNotesBySos, setAssignmentNotesBySos] = useState({});
  const [volunteerDetailState, setVolunteerDetailState] = useState({ open: false, loading: false, error: null, data: null, volunteerId: null, sosId: null });
  const [campAssignmentsData, setCampAssignmentsData] = useState(null);

  const [loading, setLoading] = useState(true);
  const [refreshingSos, setRefreshingSos] = useState(false);
  const [error, setError] = useState(null);
  const [success, setSuccess] = useState(null);

  // Forms state
  const [occInput, setOccInput] = useState('');
  const [capForm, setCapForm] = useState({ requested_capacity: 50, reason: '' });
  const [infoForm, setInfoForm] = useState({ contact_person: '', contact_phone: '', has_food: true, has_water: true, has_medical: false });
  const [taskForm, setTaskForm] = useState({ volunteer_id: '', title: '', category: 'Operations', priority: 'medium', description: '' });
  const [supplyForm, setSupplyForm] = useState({ resource_id: '', requested_quantity: 50, urgency: 'high', reason: '' });
  const [sosFilters, setSosFilters] = useState({ severity: '', status: '' });
  const [recForms, setRecForms] = useState({});
  const sosFiltersRef = useRef(sosFilters);
  sosFiltersRef.current = sosFilters;
  const sosRequestInFlightRef = useRef(false);
  const notificationsInFlightRef = useRef(false);

  const syncNotificationsFromSosPayload = useCallback((res) => {
    if (Array.isArray(res?.notifications)) {
      const unreadCount = res?.unread_notifications_count ?? res.notifications.filter((n) => n.is_unread).length;
      setNotificationsData({
        unread_count: unreadCount,
        notifications: res.notifications,
      });
      if (onUnreadCountChange) {
        onUnreadCountChange(unreadCount);
      }
      return true;
    }
    return false;
  }, [onUnreadCountChange]);

  const loadNotifications = useCallback(async () => {
    if (notificationsInFlightRef.current) return;
    notificationsInFlightRef.current = true;
    try {
      const res = await api.campAdminNotifications();
      const unreadCount = res.unread_count ?? 0;
      setNotificationsData({
        unread_count: unreadCount,
        notifications: res.notifications || [],
      });
      if (onUnreadCountChange) {
        onUnreadCountChange(unreadCount);
      }
    } catch {
      // background poll errors should not block current screen
    } finally {
      notificationsInFlightRef.current = false;
    }
  }, [onUnreadCountChange]);

  const fetchSosSilent = useCallback(async (filtersOverride) => {
    if (sosRequestInFlightRef.current) return;
    sosRequestInFlightRef.current = true;
    const activeFilters = filtersOverride || sosFiltersRef.current;
    const qs = new URLSearchParams({ include_notifications: '1' });
    if (activeFilters.severity) qs.set('severity', activeFilters.severity);
    if (activeFilters.status) qs.set('status', activeFilters.status);
    setRefreshingSos(true);
    try {
      const res = await api.campAdminSosRequests(qs.toString() ? `?${qs.toString()}` : '');
      setSosData(res);
      syncNotificationsFromSosPayload(res);
    } catch {
      // keep existing SOS view visible during background refresh
    } finally {
      sosRequestInFlightRef.current = false;
      setRefreshingSos(false);
    }
  }, [syncNotificationsFromSosPayload]);

  const sectionCacheRef = useRef({});
  sectionCacheRef.current = {
    overview,
    info: campInfo,
    occupancy: occupancyData,
    volunteers: volunteersData,
    resources: resourcesData,
    requests: supplyData,
    sos: sosData,
    activities,
  };

  const loadSection = useCallback(async () => {
    if (activeSection === 'map' || activeSection === 'attendance' || activeSection === 'simulation') {
      setLoading(false);
      return;
    }
    const hasCached = Boolean(sectionCacheRef.current[activeSection]);
    if (!hasCached) {
      setLoading(true);
    }
    setError(null);
    try {
      if (activeSection === 'overview') {
        const res = await api.campAdminOverview();
        setOverview(res);
        const unreadCount = res?.metrics?.unread_notifications_count ?? 0;
        if (unreadCount === 0) {
          setNotificationsData({ unread_count: 0, notifications: [] });
          if (onUnreadCountChange) onUnreadCountChange(0);
        } else {
          loadNotifications();
        }
      } else if (activeSection === 'info') {
        const res = await api.campAdminInfo();
        setCampInfo(res.camp);
        setInfoForm({
          contact_person: res.camp.contact_person || '',
          contact_phone: res.camp.contact_phone || '',
          has_food: !!res.camp.has_food,
          has_water: !!res.camp.has_water,
          has_medical: !!res.camp.has_medical,
        });
      } else if (activeSection === 'occupancy') {
        const res = await api.campAdminOccupancy();
        setOccupancyData(res);
        setOccInput(String(res.camp?.current_occupancy ?? 0));
      } else if (activeSection === 'volunteers') {
        const [volsRes, assignRes] = await Promise.all([
          api.campAdminVolunteers(),
          api.campAdminAssignments(),
        ]);
        setVolunteersData(volsRes);
        setCampAssignmentsData(assignRes);
      } else if (activeSection === 'resources') {
        setResourcesData(await api.campAdminResources());
      } else if (activeSection === 'requests') {
        setSupplyData(await api.campAdminSupplyRequests());
      } else if (activeSection === 'sos') {
        const qs = new URLSearchParams({ include_notifications: '1' });
        if (sosFilters.severity) qs.set('severity', sosFilters.severity);
        if (sosFilters.status) qs.set('status', sosFilters.status);
        const res = await api.campAdminSosRequests(qs.toString() ? `?${qs.toString()}` : '');
        setSosData(res);
        if (!syncNotificationsFromSosPayload(res)) {
          const unreadCount = res?.unread_notifications_count ?? 0;
          if (unreadCount === 0) {
            setNotificationsData({ unread_count: 0, notifications: [] });
            if (onUnreadCountChange) onUnreadCountChange(0);
          } else {
            loadNotifications();
          }
        }
      } else if (activeSection === 'activities') {
        const res = await api.campAdminActivities();
        setActivities(res.activities || []);
      }
    } catch (err) {
      setError(err.message || 'Failed to load camp section.');
    } finally {
      setLoading(false);
    }
  }, [activeSection, sosFilters, loadNotifications, onUnreadCountChange, syncNotificationsFromSosPayload]);

  useEffect(() => {
    loadSection();
  }, [loadSection]);

  useEffect(() => {
    const timer = setInterval(() => {
      if (typeof document !== 'undefined' && document.hidden) return;
      if (activeSection === 'sos') {
        fetchSosSilent();
      } else {
        loadNotifications();
      }
    }, 30000);
    return () => clearInterval(timer);
  }, [loadNotifications, fetchSosSilent, activeSection]);

  const handleMarkNotificationRead = async (notificationId) => {
    try {
      const res = await api.campAdminMarkNotificationRead(notificationId);
      setNotificationsData((prev) => ({
        unread_count: res.unread_count ?? Math.max(0, prev.unread_count - 1),
        notifications: prev.notifications.map((n) =>
          n.id === notificationId ? { ...n, is_unread: false, read_at: res.notification?.read_at || new Date().toISOString() } : n
        ),
      }));
      if (onUnreadCountChange) {
        onUnreadCountChange(res.unread_count ?? 0);
      }
    } catch (err) {
      setError(err.message || 'Unable to mark notification as read.');
    }
  };

  const handleMarkAllRead = async () => {
    try {
      await api.campAdminMarkAllNotificationsRead();
      setNotificationsData((prev) => ({
        unread_count: 0,
        notifications: prev.notifications.map((n) => ({ ...n, is_unread: false, read_at: n.read_at || new Date().toISOString() })),
      }));
      if (onUnreadCountChange) {
        onUnreadCountChange(0);
      }
    } catch (err) {
      setError(err.message || 'Unable to mark notifications as read.');
    }
  };

  const handleSosStatusUpdate = async (r, nextStatus) => {
    const targetStatus = nextStatus || sosStatusEdits[r.id]?.status;
    if (!targetStatus) return;
    setError(null);
    setSuccess(null);
    setSosStatusEdits((prev) => ({ ...prev, [r.id]: { ...prev[r.id], saving: true } }));
    try {
      const res = await api.campAdminUpdateSosStatus(r.id, {
        status: targetStatus,
        note: sosStatusEdits[r.id]?.note || undefined,
      });
      setSuccess(res.message || `Updated ${r.tracking_code || r.request_number} to ${targetStatus}.`);
      setSosStatusEdits((prev) => ({ ...prev, [r.id]: { status: '', note: '', saving: false } }));
      if (TERMINAL_SOS_STATUSES.includes(String(targetStatus).toLowerCase())) {
        setNearbyBySos((prev) => ({ ...prev, [r.id]: { ...(prev[r.id] || {}), open: false } }));
      }
      await fetchSosSilent();
      await loadNotifications();
    } catch (err) {
      setSosStatusEdits((prev) => ({ ...prev, [r.id]: { ...prev[r.id], saving: false } }));
      setError(err.message || 'Unable to update SOS status.');
    }
  };

  const handleFindNearbyVolunteers = async (sosId) => {
    setError(null);
    setNearbyBySos((prev) => ({
      ...prev,
      [sosId]: { ...(prev[sosId] || {}), open: true, loading: true, error: null },
    }));
    try {
      const qs = new URLSearchParams();
      if (nearbyParams.radius_km) qs.set('radius_km', nearbyParams.radius_km);
      if (nearbyParams.freshness_minutes) qs.set('freshness_minutes', nearbyParams.freshness_minutes);
      const res = await api.campAdminNearbyVolunteers(sosId, qs.toString() ? `?${qs.toString()}` : '');
      setNearbyBySos((prev) => ({
        ...prev,
        [sosId]: {
          open: true,
          loading: false,
          error: null,
          data: res,
        },
      }));
    } catch (err) {
      setNearbyBySos((prev) => ({
        ...prev,
        [sosId]: { open: true, loading: false, error: err.message || 'Unable to identify nearby volunteers.' },
      }));
    }
  };

  const handleViewVolunteerDetails = async (volunteerId, sosId = null) => {
    setVolunteerDetailState({
      open: true,
      loading: true,
      error: null,
      data: null,
      volunteerId,
      sosId,
    });
    try {
      const res = await api.campAdminVolunteerDetail(volunteerId);
      setVolunteerDetailState({
        open: true,
        loading: false,
        error: null,
        data: res,
        volunteerId,
        sosId,
      });
    } catch (err) {
      setVolunteerDetailState({
        open: true,
        loading: false,
        error: err.message || 'Unable to load volunteer details.',
        data: null,
        volunteerId,
        sosId,
      });
    }
  };

  const handleApproveAndAssignVolunteer = async (sosId, volunteerId, customNotes = null) => {
    setError(null);
    setSuccess(null);
    setAssigningSosVol((prev) => ({ ...prev, [sosId]: volunteerId }));
    try {
      const payload = { volunteer_id: volunteerId };
      const noteText = typeof customNotes === 'string' ? customNotes.trim() : '';
      if (noteText) {
        payload.notes = noteText;
      }
      const targetSos = (sosData?.sos_requests || []).find((item) => item.id === sosId);
      const cat = selectedCatBySos[sosId] !== undefined
        ? selectedCatBySos[sosId]
        : (targetSos?.assistance_fulfillment?.remaining_to_assign?.[0] || '');
      if (cat) {
        payload.assistance_category = cat;
      }
      const res = await api.campAdminAssignVolunteer(sosId, payload);
      setSuccess(res.message || 'Volunteer approved and notified.');
      setSelectedVolBySos((prev) => ({ ...prev, [sosId]: null }));
      setSelectedCatBySos((prev) => {
        const next = { ...prev };
        delete next[sosId];
        return next;
      });
      setAssignmentNotesBySos((prev) => ({ ...prev, [sosId]: '' }));
      await fetchSosSilent();
      await handleFindNearbyVolunteers(sosId);
    } catch (err) {
      setError(err.message || 'Unable to approve and assign volunteer.');
    } finally {
      setAssigningSosVol((prev) => ({ ...prev, [sosId]: null }));
    }
  };

  if (activeSection === 'simulation') {
    return <SimulationMapPanel role="camp_admin" />;
  }

  if (activeSection === 'map') {
    return (
      <CampMapView
        onNavigateSection={setActiveSection}
        focusedSosId={focusedSosId}
        cachedMapData={mapCache}
        onMapDataChange={setMapCache}
      />
    );
  }
  if (activeSection === 'attendance') return <CampPinVerificationSection />;

  const unreadNotifications = (notificationsData.notifications || []).filter((n) => n.is_unread);

  return (
    <div className="space-y-5">
      <AdminBanner error={error} success={success} onDismiss={() => { setError(null); setSuccess(null); }} />

      {notificationsData.unread_count > 0 && (
        <div className="bg-rose-50 border border-rose-200 rounded-2xl p-4 space-y-2.5 text-xs">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <div className="flex items-center gap-2 font-bold text-rose-900">
              <Bell className="w-4 h-4 text-rose-600 animate-pulse" />
              <span>
                {notificationsData.unread_count} New Emergency SOS Notification{notificationsData.unread_count > 1 ? 's' : ''} for Your Camp
              </span>
            </div>
            <div className="flex items-center gap-2">
              {activeSection !== 'sos' && (
                <button
                  type="button"
                  onClick={() => setActiveSection('sos')}
                  className="px-2.5 py-1 rounded-lg bg-rose-600 text-white font-semibold hover:bg-rose-700 cursor-pointer"
                >
                  Open SOS Monitoring
                </button>
              )}
              <button
                type="button"
                onClick={handleMarkAllRead}
                className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg border border-rose-300 bg-white text-rose-800 font-semibold hover:bg-rose-100 cursor-pointer"
              >
                <Check className="w-3 h-3" /> Mark All Read
              </button>
            </div>
          </div>
          <div className="space-y-1.5">
            {unreadNotifications.slice(0, 3).map((n) => (
              <div key={n.id} className="bg-white rounded-xl border border-rose-200 px-3 py-2 flex flex-wrap items-center justify-between gap-2">
                <div className="space-y-0.5">
                  <div className="flex flex-wrap items-center gap-2">
                    <span className="font-bold text-[#172033]">{n.tracking_code}</span>
                    <StatusBadge status={n.priority} />
                    <span className="text-[#5B6475] font-medium">{n.emergency_type}</span>
                    <span className="text-[#5B6475]">· {n.people_affected} affected</span>
                  </div>
                  <p className="text-[11px] text-[#5B6475]">
                    {n.location_name || 'GPS Location'}
                    {n.latitude !== null && n.longitude !== null ? ` (${Number(n.latitude).toFixed(4)}, ${Number(n.longitude).toFixed(4)})` : ''}
                    {Array.isArray(n.required_resources) && n.required_resources.length > 0 ? ` · Needs: ${n.required_resources.join(', ')}` : ''}
                  </p>
                </div>
                <div className="flex items-center gap-1.5">
                  <button
                    type="button"
                    onClick={async () => {
                      await handleMarkNotificationRead(n.id);
                      setActiveSection('sos');
                    }}
                    className="px-2.5 py-1 rounded-lg bg-blue-600 text-white font-semibold hover:bg-blue-700 cursor-pointer"
                  >
                    View SOS
                  </button>
                  <button
                    type="button"
                    onClick={() => handleMarkNotificationRead(n.id)}
                    className="px-2 py-1 rounded-lg border border-[#D8DEE8] text-[#5B6475] hover:bg-slate-50 cursor-pointer"
                  >
                    Mark Read
                  </button>
                </div>
              </div>
            ))}
          </div>
        </div>
      )}

      {loading ? (
        <AdminLoadingState />
      ) : (
        <>
          {/* 1. CAMP OVERVIEW */}
          {activeSection === 'overview' && overview && (
            <div className="space-y-6">
              <div className="bg-white rounded-2xl border border-[#D8DEE8] p-5 flex flex-wrap items-center justify-between gap-4">
                <div>
                  <div className="flex items-center gap-2">
                    <h2 className="text-lg font-bold text-[#172033]">{overview.camp.shelter_name}</h2>
                    <StatusBadge status={overview.camp.status === 'OPEN' ? 'available' : 'high'} label={overview.camp.status} />
                  </div>
                  <p className="text-xs text-[#5B6475] mt-0.5">{overview.camp.area} · {overview.camp.organization_name || 'Assigned Camp'}</p>
                </div>
                <button type="button" onClick={loadSection} className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-[#D8DEE8] text-xs font-semibold hover:bg-slate-50 cursor-pointer">
                  <RefreshCw className="w-3.5 h-3.5" /> Refresh
                </button>
              </div>

              <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                {[
                  { label: 'Total Camp Capacity', value: overview.metrics.capacity, sub: `${overview.metrics.available_capacity} beds free`, icon: Home, nav: 'occupancy' },
                  { label: 'Current Occupancy', value: `${overview.metrics.current_occupancy} (${overview.metrics.occupancy_percent}%)`, sub: overview.metrics.occupancy_percent >= 80 ? 'Nearing full capacity' : 'Healthy headroom', icon: Users, nav: 'occupancy' },
                  { label: 'Assigned Volunteers', value: overview.metrics.assigned_volunteers_count, sub: `${overview.metrics.checked_in_volunteers_count} checked in now`, icon: UserCheck, nav: 'volunteers' },
                  { label: 'Active Camp Tasks', value: overview.metrics.active_camp_activities, sub: `${overview.metrics.pending_resource_requests} pending supply requests`, icon: Activity, nav: 'volunteers' },
                  { label: 'Low-Stock Alerts', value: overview.metrics.low_stock_alerts, sub: 'Camp supplies <= 50 units', icon: Package, nav: 'resources' },
                  { label: 'Assigned Camp Pending SOS', value: overview.metrics.relevant_pending_sos, sub: `${overview.metrics.unread_notifications_count || 0} unread alerts`, icon: AlertTriangle, nav: 'sos' },
                ].map((c) => {
                  const Icon = c.icon;
                  return (
                    <button key={c.label} type="button" onClick={() => setActiveSection(c.nav)} className="bg-white rounded-2xl border border-[#D8DEE8] p-4 text-left hover:border-blue-300 cursor-pointer">
                      <div className="flex justify-between items-center">
                        <Icon className="w-5 h-5 text-blue-600" />
                        <ArrowUpRight className="w-4 h-4 text-slate-300" />
                      </div>
                      <p className="text-xl font-extrabold text-[#172033] mt-3">{c.value}</p>
                      <p className="text-xs font-bold text-[#172033]">{c.label}</p>
                      <p className="text-[11px] text-[#5B6475] mt-0.5">{c.sub}</p>
                    </button>
                  );
                })}
              </div>

              <div className="bg-white rounded-2xl border border-[#D8DEE8] p-5 space-y-3">
                <h3 className="text-sm font-bold text-[#172033]">Recent Camp Activities</h3>
                {overview.recent_activities?.length === 0 ? (
                  <p className="text-xs text-[#5B6475]">No recent camp events recorded yet.</p>
                ) : (
                  <div className="divide-y divide-slate-100 text-xs">
                    {overview.recent_activities.map((a) => (
                      <div key={a.id} className="py-2 flex justify-between gap-2">
                        <span><strong className="uppercase text-[10px] text-blue-700 mr-2">{a.category}</strong>{a.summary}</span>
                        <span className="text-[#5B6475] whitespace-nowrap">{a.timestamp ? new Date(a.timestamp).toLocaleString() : '—'}</span>
                      </div>
                    ))}
                  </div>
                )}
              </div>
            </div>
          )}

          {/* 2. CAMP INFORMATION */}
          {activeSection === 'info' && campInfo && (
            <form
              onSubmit={async (e) => {
                e.preventDefault();
                setError(null); setSuccess(null);
                try {
                  const res = await api.campAdminUpdateInfo(infoForm);
                  setCampInfo(res.camp);
                  setSuccess(res.message);
                } catch (err) {
                  setError(err.message);
                }
              }}
              className="bg-white rounded-2xl border border-[#D8DEE8] p-6 max-w-2xl space-y-4 text-xs"
            >
              <h2 className="text-base font-bold text-[#172033]">Assigned Camp Information</h2>
              <div className="grid grid-cols-2 gap-3 bg-slate-50 p-3 rounded-xl">
                <p><strong>Camp Name:</strong> {campInfo.shelter_name}</p>
                <p><strong>Area:</strong> {campInfo.area}</p>
                <p><strong>Capacity:</strong> {campInfo.current_occupancy} / {campInfo.capacity}</p>
                <p><strong>Status:</strong> {campInfo.status}</p>
              </div>
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <label className="font-semibold block mb-1">Camp Contact Person</label>
                  <input value={infoForm.contact_person} onChange={(e) => setInfoForm({ ...infoForm, contact_person: e.target.value })} className="w-full h-9 px-3 rounded-xl border border-[#D8DEE8]" />
                </div>
                <div>
                  <label className="font-semibold block mb-1">Contact Phone</label>
                  <input value={infoForm.contact_phone} onChange={(e) => setInfoForm({ ...infoForm, contact_phone: e.target.value })} className="w-full h-9 px-3 rounded-xl border border-[#D8DEE8]" />
                </div>
              </div>
              <div className="flex flex-wrap gap-4 pt-1">
                {[['has_food', 'Food Available'], ['has_water', 'Drinking Water'], ['has_medical', 'Medical Support']].map(([k, lbl]) => (
                  <label key={k} className="inline-flex items-center gap-2 font-semibold cursor-pointer">
                    <input type="checkbox" checked={infoForm[k]} onChange={(e) => setInfoForm({ ...infoForm, [k]: e.target.checked })} />
                    {lbl}
                  </label>
                ))}
              </div>
              <button type="submit" className="px-4 py-2 rounded-xl bg-blue-600 text-white font-bold hover:bg-blue-700 cursor-pointer">
                Save Permitted Camp Details
              </button>
            </form>
          )}

          {/* 3. OCCUPANCY MONITORING */}
          {activeSection === 'occupancy' && occupancyData?.camp && (
            <div className="grid grid-cols-1 lg:grid-cols-2 gap-4 text-xs">
              <form
                onSubmit={async (e) => {
                  e.preventDefault();
                  setError(null); setSuccess(null);
                  try {
                    const res = await api.campAdminUpdateOccupancy(Number(occInput));
                    setSuccess(res.message);
                    await loadSection();
                  } catch (err) {
                    setError(err.message);
                  }
                }}
                className="bg-white rounded-2xl border border-[#D8DEE8] p-5 space-y-4"
              >
                <h3 className="text-sm font-bold text-[#172033]">Occupancy Monitoring</h3>
                <div className="space-y-1">
                  <div className="flex justify-between font-semibold">
                    <span>Occupied: {occupancyData.camp.current_occupancy} / {occupancyData.camp.capacity}</span>
                    <span>{occupancyData.camp.occupancy_percent}%</span>
                  </div>
                  <div className="w-full h-3 bg-slate-100 rounded-full overflow-hidden">
                    <div className={`h-full ${occupancyData.camp.occupancy_percent >= 85 ? 'bg-rose-600' : 'bg-blue-600'}`} style={{ width: `${occupancyData.camp.occupancy_percent}%` }} />
                  </div>
                  {occupancyData.camp.occupancy_percent >= 80 && (
                    <p className="text-amber-700 font-semibold pt-1">Camp is nearing full capacity ({occupancyData.camp.available_capacity} beds left).</p>
                  )}
                </div>
                <div className="flex gap-2">
                  <input type="number" min={0} max={occupancyData.camp.capacity} value={occInput} onChange={(e) => setOccInput(e.target.value)} className="w-32 h-9 px-3 rounded-xl border border-[#D8DEE8]" />
                  <button type="submit" className="px-4 py-2 rounded-xl bg-blue-600 text-white font-bold hover:bg-blue-700 cursor-pointer">Update Occupancy</button>
                </div>
              </form>

              <form
                onSubmit={async (e) => {
                  e.preventDefault();
                  setError(null); setSuccess(null);
                  try {
                    const res = await api.campAdminRequestCapacity({ requested_capacity: Number(capForm.requested_capacity), reason: capForm.reason });
                    setSuccess(res.message);
                    setCapForm({ requested_capacity: 50, reason: '' });
                    await loadSection();
                  } catch (err) {
                    setError(err.message);
                  }
                }}
                className="bg-white rounded-2xl border border-[#D8DEE8] p-5 space-y-3"
              >
                <h3 className="text-sm font-bold text-[#172033]">Request Additional Capacity (To Main Admin)</h3>
                <input type="number" min={1} required value={capForm.requested_capacity} onChange={(e) => setCapForm({ ...capForm, requested_capacity: e.target.value })} className="w-full h-9 px-3 rounded-xl border border-[#D8DEE8]" placeholder="Additional beds needed" />
                <textarea required rows={2} value={capForm.reason} onChange={(e) => setCapForm({ ...capForm, reason: e.target.value })} className="w-full p-2.5 rounded-xl border border-[#D8DEE8]" placeholder="Reason for capacity expansion..." />
                <button type="submit" className="px-4 py-2 rounded-xl bg-emerald-600 text-white font-bold hover:bg-emerald-700 cursor-pointer">Submit Capacity Request</button>
              </form>
            </div>
          )}

          {/* 4. VOLUNTEER COORDINATION */}
          {activeSection === 'volunteers' && volunteersData && (
            <div className="space-y-5 text-xs">
              <div className="bg-white rounded-2xl border border-[#D8DEE8] p-5 space-y-3">
                <h3 className="text-sm font-bold text-[#172033]">Camp-Assigned Volunteers ({volunteersData.volunteers?.length || 0})</h3>
                {volunteersData.volunteers?.length === 0 ? (
                  <AdminEmptyState title="No volunteers assigned to this camp" />
                ) : (
                  <div className="overflow-x-auto">
                    <table className="w-full text-left">
                      <thead className="bg-slate-50 border-b border-[#D8DEE8] text-[10px] uppercase text-[#5B6475]">
                        <tr>
                          <th className="px-3 py-2">Volunteer</th>
                          <th className="px-3 py-2">Contact &amp; Skills</th>
                          <th className="px-3 py-2">Status</th>
                          <th className="px-3 py-2">Check-In</th>
                        </tr>
                      </thead>
                        <tbody className="divide-y divide-slate-100">
                          {volunteersData.volunteers.map((v) => (
                            <tr key={v.volunteer_id}>
                              <td className="px-3 py-2.5 font-bold text-[#172033]">{v.name} ({v.volunteer_code})</td>
                              <td className="px-3 py-2.5 text-[#5B6475]">{v.phone} · {v.skills}</td>
                              <td className="px-3 py-2.5"><StatusBadge status={v.is_available ? 'available' : 'assigned'} label={v.assignment_status} /></td>
                              <td className="px-3 py-2.5">
                                <div className="flex flex-wrap items-center gap-2">
                                  {v.active_attendance ? <StatusBadge status="in_progress" label={v.active_attendance.status_label} /> : <span>Not checked in</span>}
                                  <button
                                    type="button"
                                    onClick={() => handleViewVolunteerDetails(v.volunteer_id)}
                                    className="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg border border-[#D8DEE8] text-[11px] font-semibold text-[#172033] hover:bg-slate-50 cursor-pointer"
                                  >
                                    <Eye className="w-3 h-3" /> Details
                                  </button>
                                </div>
                              </td>
                            </tr>
                          ))}
                        </tbody>
                      </table>
                    </div>
                  )}
                </div>

                {campAssignmentsData && (
                  <div className="bg-white rounded-2xl border border-[#D8DEE8] p-5 space-y-3">
                    <h3 className="text-sm font-bold text-[#172033] flex items-center gap-2">
                      <History className="w-4 h-4 text-blue-600" />
                      Camp SOS Assignment History ({campAssignmentsData.total_count ?? 0})
                    </h3>
                    {(campAssignmentsData.assignment_history || []).length === 0 ? (
                      <p className="text-xs text-[#5B6475]">No emergency SOS volunteer assignments recorded for this camp yet.</p>
                    ) : (
                      <div className="divide-y divide-slate-100">
                        {campAssignmentsData.assignment_history.map((a) => (
                          <div key={a.id} className="py-2.5 flex flex-wrap items-center justify-between gap-2 text-xs">
                            <div>
                              <span className="font-bold text-[#172033]">{a.tracking_code || `SOS #${a.emergency_request_id}`}</span>
                              <span className="text-[#5B6475]"> · {a.volunteer_name} ({a.volunteer_code})</span>
                              {a.assigned_by_name && <span className="text-[#5B6475]"> · Assigned by {a.assigned_by_name}</span>}
                              {a.notes && <p className="text-[11px] text-[#5B6475] mt-0.5">{a.notes}</p>}
                              {a.rejection_reason && <p className="text-[11px] text-rose-700 mt-0.5">Rejected: {a.rejection_reason}</p>}
                            </div>
                            <div className="flex items-center gap-2">
                              <StatusBadge status={a.status} />
                              <span className="text-[11px] text-[#5B6475]">
                                {a.assigned_at ? new Date(a.assigned_at).toLocaleString() : '—'}
                              </span>
                            </div>
                          </div>
                        ))}
                      </div>
                    )}
                  </div>
                )}

              <form
                onSubmit={async (e) => {
                  e.preventDefault();
                  setError(null); setSuccess(null);
                  try {
                    const res = await api.campAdminAssignTask(taskForm.volunteer_id, taskForm);
                    setSuccess(res.message);
                    setTaskForm({ volunteer_id: '', title: '', category: 'Operations', priority: 'medium', description: '' });
                    await loadSection();
                  } catch (err) {
                    setError(err.message);
                  }
                }}
                className="bg-white rounded-2xl border border-[#D8DEE8] p-5 space-y-3"
              >
                <h3 className="text-sm font-bold text-[#172033] flex items-center gap-1.5"><Plus className="w-4 h-4 text-blue-600" /> Assign Camp Task</h3>
                <div className="grid grid-cols-1 sm:grid-cols-3 gap-2">
                  <select required value={taskForm.volunteer_id} onChange={(e) => setTaskForm({ ...taskForm, volunteer_id: e.target.value })} className="h-9 px-2 rounded-xl border border-[#D8DEE8] bg-white">
                    <option value="">Select Camp Volunteer...</option>
                    {(volunteersData.volunteers || []).map((v) => <option key={v.volunteer_id} value={v.volunteer_id}>{v.name}</option>)}
                  </select>
                  <input required value={taskForm.title} onChange={(e) => setTaskForm({ ...taskForm, title: e.target.value })} placeholder="Task title (e.g., Ration Distribution)" className="h-9 px-3 rounded-xl border border-[#D8DEE8]" />
                  <select value={taskForm.priority} onChange={(e) => setTaskForm({ ...taskForm, priority: e.target.value })} className="h-9 px-2 rounded-xl border border-[#D8DEE8] bg-white">
                    <option value="low">Low</option><option value="medium">Medium</option><option value="high">High</option><option value="critical">Critical</option>
                  </select>
                </div>
                <button type="submit" className="px-4 py-2 rounded-xl bg-blue-600 text-white font-bold hover:bg-blue-700 cursor-pointer">Assign Camp Task</button>
              </form>
            </div>
          )}

          {/* 5. CAMP RESOURCES (READ-ONLY) */}
          {activeSection === 'resources' && resourcesData && (
            <div className="space-y-4 text-xs">
              <div className="bg-white rounded-2xl border border-[#D8DEE8] p-5 space-y-3">
                <h3 className="text-sm font-bold text-[#172033]">Assigned Camp Inventory (Read-Only Monitoring)</h3>
                {resourcesData.inventories?.length === 0 ? (
                  <AdminEmptyState title="No camp stock allocated yet" />
                ) : (
                  <table className="w-full text-left">
                    <thead className="bg-slate-50 border-b border-[#D8DEE8] text-[10px] uppercase text-[#5B6475]">
                      <tr><th className="px-3 py-2">Item</th><th className="px-3 py-2">Category</th><th className="px-3 py-2">Total Stock</th><th className="px-3 py-2">Reserved</th><th className="px-3 py-2">Available</th><th className="px-3 py-2">Alert</th></tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                      {resourcesData.inventories.map((inv) => (
                        <tr key={inv.id}>
                          <td className="px-3 py-2.5 font-bold text-[#172033]">{inv.item_name}</td>
                          <td className="px-3 py-2.5 capitalize">{inv.category}</td>
                          <td className="px-3 py-2.5 font-semibold">{inv.quantity} {inv.unit}</td>
                          <td className="px-3 py-2.5 text-amber-700 font-semibold">{inv.reserved_quantity ?? 0} {inv.unit}</td>
                          <td className="px-3 py-2.5 font-bold text-[#172033]">{inv.available_quantity ?? inv.quantity} {inv.unit}</td>
                          <td className="px-3 py-2.5"><StatusBadge status={inv.is_low_stock ? 'high' : 'available'} label={inv.is_low_stock ? 'Low Stock' : 'Sufficient'} /></td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                )}
              </div>
              <div className="bg-white rounded-2xl border border-[#D8DEE8] p-5 space-y-2">
                <h3 className="text-sm font-bold text-[#172033]">Stock Movements &amp; Consumption</h3>
                {(resourcesData.movements || []).map((m) => (
                  <div key={m.id} className="p-2.5 rounded-xl bg-slate-50 flex justify-between">
                    <span><strong>{m.movement_type}</strong> {m.quantity}x {m.item_name} — {m.notes || 'Camp log'}</span>
                    <span className="text-[#5B6475]">{m.created_at ? new Date(m.created_at).toLocaleString() : ''}</span>
                  </div>
                ))}
              </div>
            </div>
          )}

          {/* 6. RESOURCE REQUESTS */}
          {activeSection === 'requests' && supplyData && (
            <div className="space-y-4 text-xs">
              <form
                onSubmit={async (e) => {
                  e.preventDefault();
                  setError(null); setSuccess(null);
                  try {
                    const res = await api.campAdminStoreSupplyRequest({ ...supplyForm, resource_id: Number(supplyForm.resource_id), requested_quantity: Number(supplyForm.requested_quantity) });
                    setSuccess(res.message);
                    setSupplyForm({ resource_id: '', requested_quantity: 50, urgency: 'high', reason: '' });
                    await loadSection();
                  } catch (err) {
                    setError(err.message);
                  }
                }}
                className="bg-white rounded-2xl border border-[#D8DEE8] p-5 space-y-3"
              >
                <h3 className="text-sm font-bold text-[#172033]">Submit Resource Request (To Organization / Main Admin)</h3>
                <div className="grid grid-cols-1 sm:grid-cols-3 gap-2">
                  <select required value={supplyForm.resource_id} onChange={(e) => setSupplyForm({ ...supplyForm, resource_id: e.target.value })} className="h-9 px-2 rounded-xl border border-[#D8DEE8] bg-white">
                    <option value="">Select Resource...</option>
                    {(supplyData.catalog || []).map((c) => <option key={c.resource_id} value={c.resource_id}>{c.item_name} ({c.quantity_available} {c.unit} in org)</option>)}
                  </select>
                  <input required type="number" min={1} value={supplyForm.requested_quantity} onChange={(e) => setSupplyForm({ ...supplyForm, requested_quantity: e.target.value })} className="h-9 px-3 rounded-xl border border-[#D8DEE8]" placeholder="Quantity" />
                  <select value={supplyForm.urgency} onChange={(e) => setSupplyForm({ ...supplyForm, urgency: e.target.value })} className="h-9 px-2 rounded-xl border border-[#D8DEE8] bg-white">
                    <option value="low">Low</option><option value="medium">Medium</option><option value="high">High</option><option value="critical">Critical</option>
                  </select>
                </div>
                <input required value={supplyForm.reason} onChange={(e) => setSupplyForm({ ...supplyForm, reason: e.target.value })} placeholder="Reason for camp resource request..." className="w-full h-9 px-3 rounded-xl border border-[#D8DEE8]" />
                <button type="submit" className="px-4 py-2 rounded-xl bg-blue-600 text-white font-bold hover:bg-blue-700 cursor-pointer">Submit Request</button>
              </form>

              <div className="bg-white rounded-2xl border border-[#D8DEE8] p-5 space-y-2">
                <h3 className="text-sm font-bold text-[#172033]">Submitted Camp Requests ({supplyData.supply_requests?.length || 0})</h3>
                {supplyData.supply_requests?.length === 0 ? (
                  <AdminEmptyState title="No supply requests submitted yet" />
                ) : (
                  supplyData.supply_requests.map((sr) => (
                    <div key={sr.id} className="p-3 rounded-xl border border-[#D8DEE8] flex justify-between items-center">
                      <div>
                        <p className="font-bold text-[#172033]">Request #{sr.id}: {sr.items?.map((i) => `${i.requested_quantity}x ${i.item_name}`).join(', ')}</p>
                        <p className="text-[#5B6475]">{sr.items?.[0]?.reason}</p>
                      </div>
                      <StatusBadge status={sr.status === 'PENDING_REVIEW' ? 'pending' : sr.status.toLowerCase()} label={sr.status} />
                    </div>
                  ))
                )}
              </div>
            </div>
          )}

          {/* 7. SOS MONITORING & STATUS MANAGEMENT */}
          {activeSection === 'sos' && sosData && (
            <div className="space-y-4 text-xs">
              {sosData.camp && (
                <div className="bg-blue-50/70 border border-blue-200 rounded-2xl px-4 py-2.5 flex flex-wrap items-center justify-between gap-2">
                  <div className="flex items-center gap-2 text-[#172033]">
                    <Home className="w-4 h-4 text-blue-600 shrink-0" />
                    <span>
                      Assigned Camp Scope: <strong>{sosData.camp.shelter_name}</strong> (#{sosData.camp.shelter_id} · {sosData.camp.area || 'Active Camp'})
                    </span>
                  </div>
                  <span className="text-[11px] font-semibold text-blue-800">
                    Showing only SOS requests linked to this camp
                  </span>
                </div>
              )}
              <div className="bg-white rounded-2xl border border-[#D8DEE8] p-4 flex flex-wrap items-center justify-between gap-3">
                <div className="flex flex-wrap gap-3">
                  <select value={sosFilters.severity} onChange={(e) => setSosFilters({ ...sosFilters, severity: e.target.value })} className="h-9 px-3 rounded-xl border border-[#D8DEE8] bg-white">
                    <option value="">All Severities</option>
                    <option value="critical">Critical</option>
                    <option value="high">High</option>
                    <option value="medium">Medium</option>
                    <option value="low">Low</option>
                  </select>
                  <select value={sosFilters.status} onChange={(e) => setSosFilters({ ...sosFilters, status: e.target.value })} className="h-9 px-3 rounded-xl border border-[#D8DEE8] bg-white">
                    <option value="">All Active Statuses</option>
                    <option value="pending">Pending</option>
                    <option value="processing">Processing</option>
                    <option value="assigned">Assigned</option>
                    <option value="accepted">Accepted</option>
                    <option value="in_progress">In Progress</option>
                    <option value="resolved">Resolved</option>
                    <option value="cancelled">Cancelled</option>
                  </select>
                </div>
                <div className="flex items-center gap-2">
                  <span className="text-[11px] text-[#5B6475]">Auto-refreshing every 30s</span>
                  <button
                    type="button"
                    onClick={() => {
                      fetchSosSilent();
                    }}
                    disabled={refreshingSos}
                    className="inline-flex items-center gap-1.5 h-9 px-3 rounded-xl border border-[#D8DEE8] bg-white hover:bg-slate-50 font-semibold text-[#172033] disabled:opacity-60 cursor-pointer"
                  >
                    <RefreshCw className={`w-3.5 h-3.5 ${refreshingSos ? 'animate-spin' : ''}`} />
                    Refresh
                  </button>
                </div>
              </div>

              {sosData.sos_requests?.length === 0 ? (
                <AdminEmptyState title="No SOS requests assigned to your camp" subtitle="New emergency requests routed to your camp will appear automatically." />
              ) : (
                <div className="space-y-3">
                  {sosData.sos_requests.map((r) => {
                    const nextOptions = Array.isArray(r.allowed_next_statuses) ? r.allowed_next_statuses : [];
                    const selectedNext = sosStatusEdits[r.id]?.status || nextOptions[0] || '';
                    const isSaving = !!sosStatusEdits[r.id]?.saving;
                    const normalizedStatus = String(r.status || '').toLowerCase();
                    const isTerminalSos = Boolean(
                      r.is_terminal || r.is_resolved || TERMINAL_SOS_STATUSES.includes(normalizedStatus)
                    );
                    const hasHistory = Array.isArray(r.assignment_history) && r.assignment_history.length > 0;
                    const activeResponders = isTerminalSos
                      ? []
                      : (Array.isArray(r.assigned_volunteers) && r.assigned_volunteers.length > 0
                          ? r.assigned_volunteers.filter((av) =>
                              ACTIVE_RESCUE_STATUSES.includes(String(av?.status || 'assigned').toLowerCase())
                            )
                          : (r.assigned_volunteer && !hasHistory ? [r.assigned_volunteer] : []));

                    return (
                      <div key={r.id} className="bg-white rounded-2xl border border-[#D8DEE8] p-4 space-y-3">
                        <div className="flex flex-wrap justify-between items-start gap-2">
                          <div className="flex flex-wrap items-center gap-2">
                            <span className="font-bold text-sm text-[#172033]">{r.tracking_code || r.request_number}</span>
                            <span className="px-2 py-0.5 rounded-full bg-slate-100 text-[#172033] font-semibold">
                              {r.emergency_type || r.request_type || 'SOS'}
                            </span>
                            <StatusBadge status={r.priority} />
                            <StatusBadge status={r.status} />
                          </div>
                          <div className="flex flex-wrap items-center gap-2 text-[#5B6475]">
                            <span className="inline-flex items-center gap-1">
                              <Clock className="w-3.5 h-3.5" />
                              {r.submitted_at ? new Date(r.submitted_at).toLocaleString() : (r.created_at ? new Date(r.created_at).toLocaleString() : '—')}
                            </span>
                            {r.latitude !== null && r.longitude !== null && (
                              <>
                                {!isTerminalSos && (
                                  <button
                                    type="button"
                                    onClick={() => {
                                      const current = nearbyBySos[r.id];
                                      if (current?.open) {
                                        setNearbyBySos((prev) => ({ ...prev, [r.id]: { ...prev[r.id], open: false } }));
                                      } else {
                                        handleFindNearbyVolunteers(r.id);
                                      }
                                    }}
                                    className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-emerald-50 text-emerald-700 border border-emerald-200 font-semibold hover:bg-emerald-100 cursor-pointer"
                                  >
                                    <Navigation className="w-3 h-3" /> Find Nearby Volunteers
                                  </button>
                                )}
                                <button
                                  type="button"
                                  onClick={() => {
                                    setFocusedSosId(r.id);
                                    setActiveSection('map');
                                  }}
                                  className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-blue-50 text-blue-700 border border-blue-200 font-semibold hover:bg-blue-100 cursor-pointer"
                                >
                                  <MapPin className="w-3 h-3" /> View on Map
                                </button>
                              </>
                            )}
                          </div>
                        </div>

                        <p className="text-[#172033] font-medium">
                          {r.description || r.request_type || 'Emergency SOS alert'}
                        </p>

                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2 p-2.5 rounded-xl bg-slate-50 border border-slate-100 text-[11px] text-[#5B6475]">
                          <div>
                            <strong className="text-[#172033] block">Location &amp; GPS</strong>
                            <span>{r.location_name || 'GPS Distress'}</span>
                            {r.latitude !== null && r.longitude !== null && (
                              <span className="block font-mono text-[10px] text-[#172033]">
                                {Number(r.latitude).toFixed(5)}, {Number(r.longitude).toFixed(5)}
                              </span>
                            )}
                          </div>
                          <div>
                            <strong className="text-[#172033] block">Associated Camp</strong>
                            <span>{r.associated_camp?.shelter_name || sosData.camp?.shelter_name}</span>
                            {r.distance_km !== null && <span className="block">{r.distance_km} km away</span>}
                          </div>
                          <div>
                            <strong className="text-[#172033] block">Affected People</strong>
                            <span className="font-semibold text-[#172033]">{r.people_affected} people</span>
                          </div>
                          <div>
                            <strong className="text-[#172033] block">Required Resources</strong>
                            {Array.isArray(r.required_resources) && r.required_resources.length > 0 ? (
                              <div className="flex flex-wrap gap-1 mt-0.5">
                                {r.required_resources.map((resName) => (
                                  <span key={resName} className="px-2 py-0.5 rounded-full bg-amber-100 text-amber-900 font-semibold capitalize">
                                    {resName}
                                  </span>
                                ))}
                              </div>
                            ) : (
                              <span>None specified</span>
                            )}
                          </div>
                        </div>

                        {activeResponders.length > 0 ? (
                          <div className="p-2.5 rounded-xl bg-blue-50/70 border border-blue-200 space-y-1.5 text-[11px]">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                              <span className="font-bold text-[#172033]">
                                Assigned Responders ({activeResponders.length})
                              </span>
                              {r.assistance_fulfillment?.remaining_to_assign?.length > 0 && (
                                <span className="px-2 py-0.5 rounded-full bg-amber-100 text-amber-900 font-semibold text-[10px]">
                                  Remaining Needs: {r.assistance_fulfillment.remaining_to_assign.join(', ')}
                                </span>
                              )}
                            </div>
                            {activeResponders.map((av) => (
                              <div key={av.assignment_id || av.volunteer_id} className="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                  <span className="font-semibold text-blue-900">
                                    {av.name} ({av.volunteer_code})
                                  </span>
                                  {av.assistance_category ? <span className="ml-1.5 px-1.5 py-0.5 rounded bg-white border border-blue-200 text-blue-800 font-semibold">{av.assistance_category}</span> : null}
                                  {av.phone ? <span className="text-[#5B6475]"> · {av.phone}</span> : null}
                                  {av.skills ? <span className="text-[#5B6475]"> · {av.skills}</span> : null}
                                </div>
                                <button
                                  type="button"
                                  onClick={() => handleViewVolunteerDetails(av.volunteer_id, r.id)}
                                  className="inline-flex items-center gap-1 px-2 py-1 rounded-lg bg-white border border-blue-200 text-blue-700 font-semibold hover:bg-blue-50 cursor-pointer"
                                >
                                  <Eye className="w-3 h-3" /> View Volunteer
                                </button>
                              </div>
                            ))}
                          </div>
                        ) : (
                          <div className="px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-[11px] text-[#5B6475] flex flex-wrap items-center justify-between gap-2">
                            <span className="font-semibold text-[#172033]">No active responders</span>
                            <span>
                              {isTerminalSos
                                ? 'Rescue operation closed — see Assignment History below.'
                                : 'No volunteer is currently assigned to this active SOS.'}
                            </span>
                          </div>
                        )}

                        {Array.isArray(r.assignment_history) && r.assignment_history.length > 0 && (
                          <div className="p-2.5 rounded-xl bg-slate-50 border border-slate-200 space-y-1 text-[11px]">
                            <div className="flex items-center gap-1.5 font-bold text-[#172033]">
                              <History className="w-3.5 h-3.5 text-slate-600" />
                              <span>Assignment History ({r.assignment_history.length})</span>
                            </div>
                            <div className="space-y-1">
                              {r.assignment_history.map((hist) => (
                                <div key={hist.id} className="flex flex-wrap items-center justify-between gap-2 text-[#5B6475]">
                                  <span>
                                    <strong className="text-[#172033]">{hist.volunteer_name || `#${hist.volunteer_id}`}</strong>
                                    {hist.notes ? ` — ${hist.notes}` : ''}
                                    {hist.rejection_reason ? ` (Rejected: ${hist.rejection_reason})` : ''}
                                  </span>
                                  <span className="flex items-center gap-1.5">
                                    <StatusBadge status={hist.status} />
                                    <span>{hist.assigned_at ? new Date(hist.assigned_at).toLocaleString() : '—'}</span>
                                  </span>
                                </div>
                              ))}
                            </div>
                          </div>
                        )}

                        {nextOptions.length > 0 && (
                          <div className="flex flex-wrap items-center gap-2 pt-1 border-t border-slate-100">
                            <span className="font-semibold text-[#172033]">Update Status:</span>
                            <select
                              value={selectedNext}
                              onChange={(e) =>
                                setSosStatusEdits((prev) => ({
                                  ...prev,
                                  [r.id]: { ...prev[r.id], status: e.target.value },
                                }))
                              }
                              className="h-8 px-2.5 rounded-lg border border-[#D8DEE8] bg-white"
                            >
                              {nextOptions.map((st) => (
                                <option key={st} value={st}>
                                  {st.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase())}
                                </option>
                              ))}
                            </select>
                            <input
                              value={sosStatusEdits[r.id]?.note || ''}
                              onChange={(e) =>
                                setSosStatusEdits((prev) => ({
                                  ...prev,
                                  [r.id]: { ...prev[r.id], status: selectedNext, note: e.target.value },
                                }))
                              }
                              placeholder="Optional status note..."
                              className="flex-1 min-w-[160px] h-8 px-3 rounded-lg border border-[#D8DEE8]"
                            />
                            <button
                              type="button"
                              disabled={isSaving || !selectedNext}
                              onClick={() => handleSosStatusUpdate(r, selectedNext)}
                              className="px-3 py-1.5 rounded-lg bg-emerald-600 text-white font-semibold hover:bg-emerald-700 disabled:opacity-50 cursor-pointer"
                            >
                              {isSaving ? 'Updating...' : 'Apply Status'}
                            </button>
                          </div>
                        )}

                        {!isTerminalSos && (
                          <div className="flex flex-wrap gap-2 pt-1">
                            <input
                              value={recForms[r.id] || ''}
                              onChange={(e) => setRecForms({ ...recForms, [r.id]: e.target.value })}
                              placeholder="Add camp assistance recommendation note for Main Admin..."
                              className="flex-1 h-8 px-3 rounded-xl border border-[#D8DEE8]"
                            />
                            <button
                              type="button"
                              onClick={async () => {
                                if (!recForms[r.id]?.trim()) return;
                                setError(null); setSuccess(null);
                                try {
                                  const res = await api.campAdminRecommendSos({ emergency_request_id: r.id, recommendation_note: recForms[r.id] });
                                  setSuccess(res.message);
                                  setRecForms({ ...recForms, [r.id]: '' });
                                } catch (err) {
                                  setError(err.message);
                                }
                              }}
                              className="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl bg-blue-600 text-white font-semibold hover:bg-blue-700 cursor-pointer"
                            >
                              <Send className="w-3 h-3" /> Recommend Camp
                            </button>
                          </div>
                        )}

                        {!isTerminalSos && nearbyBySos[r.id]?.open && (
                          <div className="mt-2 p-3.5 rounded-xl bg-slate-50 border border-[#D8DEE8] space-y-3">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                              <div className="flex items-center gap-2 font-bold text-[#172033]">
                                <Navigation className="w-3.5 h-3.5 text-emerald-600" />
                                <span>Smart Ranked Camp Volunteers (Lowest Total Delivery Time)</span>
                              </div>
                              <div className="flex flex-wrap items-center gap-2 text-[11px]">
                                <label className="inline-flex items-center gap-1 text-[#5B6475]">
                                  Radius (km):
                                  <input
                                    type="number"
                                    min={1}
                                    max={500}
                                    value={nearbyParams.radius_km}
                                    onChange={(e) => setNearbyParams({ ...nearbyParams, radius_km: e.target.value })}
                                    className="w-16 h-7 px-2 rounded-lg border border-[#D8DEE8] bg-white text-[#172033]"
                                  />
                                </label>
                                <label className="inline-flex items-center gap-1 text-[#5B6475]">
                                  GPS Freshness (min):
                                  <input
                                    type="number"
                                    min={1}
                                    max={1440}
                                    value={nearbyParams.freshness_minutes}
                                    onChange={(e) => setNearbyParams({ ...nearbyParams, freshness_minutes: e.target.value })}
                                    className="w-16 h-7 px-2 rounded-lg border border-[#D8DEE8] bg-white text-[#172033]"
                                  />
                                </label>
                                <button
                                  type="button"
                                  onClick={() => handleFindNearbyVolunteers(r.id)}
                                  className="h-7 px-2.5 rounded-lg bg-white border border-[#D8DEE8] font-semibold text-[#172033] hover:bg-slate-100 cursor-pointer"
                                >
                                  Search
                                </button>
                              </div>
                            </div>

                            {nearbyBySos[r.id]?.loading ? (
                              <p className="text-[11px] text-[#5B6475]">Calculating road distances and estimated travel times...</p>
                            ) : nearbyBySos[r.id]?.error ? (
                              <p className="text-[11px] text-rose-700 font-medium">{nearbyBySos[r.id].error}</p>
                            ) : (
                              <>
                                <div className="flex flex-wrap items-center gap-2 text-[11px]">
                                  <span className="font-semibold text-[#172033]">Assistance Category (Team Dispatch):</span>
                                  <select
                                    value={selectedCatBySos[r.id] ?? (r.assistance_fulfillment?.remaining_to_assign?.[0] || '')}
                                    onChange={(e) => setSelectedCatBySos((prev) => ({ ...prev, [r.id]: e.target.value }))}
                                    className="h-7 px-2 rounded-lg border border-[#D8DEE8] bg-white font-semibold"
                                  >
                                    <option value="">General SOS</option>
                                    {(Array.isArray(r.required_resources) && r.required_resources.length > 0
                                      ? r.required_resources
                                      : ['medical', 'water', 'food', 'rescue', 'shelter']
                                    ).map((cat) => (
                                      <option key={cat} value={cat}>{cat}</option>
                                    ))}
                                  </select>
                                </div>
                                <ResourceCollectionSummary collection={nearbyBySos[r.id]?.data?.resource_collection} />

                                {nearbyBySos[r.id]?.data?.recommended_volunteer ? (
                                  <div className="p-3 rounded-xl bg-emerald-50 border border-emerald-200 flex flex-wrap items-center justify-between gap-2">
                                    <div className="space-y-1">
                                      <NearbyVolunteerBadges volunteer={nearbyBySos[r.id].data.recommended_volunteer} />
                                      <p className="text-[11px] text-emerald-900">
                                        {nearbyBySos[r.id].data.recommended_volunteer.recommendation_reason ||
                                          `${nearbyBySos[r.id].data.recommended_volunteer.estimated_travel_time_minutes} min ETA · ${nearbyBySos[r.id].data.recommended_volunteer.road_distance_km} km road`}
                                        {' · '}
                                        {(nearbyBySos[r.id].data.recommended_volunteer.current_location || nearbyBySos[r.id].data.recommended_volunteer.effective_location)?.label}
                                        {nearbyBySos[r.id].data.recommended_volunteer.skills ? ` · Skills: ${nearbyBySos[r.id].data.recommended_volunteer.skills}` : ''}
                                        {nearbyBySos[r.id].data.recommended_volunteer.phone ? ` · ${nearbyBySos[r.id].data.recommended_volunteer.phone}` : ''}
                                      </p>
                                    </div>
                                    <div className="flex flex-wrap items-center gap-1.5">
                                      <button
                                        type="button"
                                        onClick={() => handleViewVolunteerDetails(nearbyBySos[r.id].data.recommended_volunteer.volunteer_id, r.id)}
                                        className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-white border border-emerald-300 text-emerald-800 font-semibold hover:bg-emerald-100 cursor-pointer"
                                      >
                                        <Eye className="w-3.5 h-3.5" /> Details
                                      </button>
                                      <button
                                        type="button"
                                        disabled={Boolean(assigningSosVol[r.id]) || (Boolean(r.assigned_volunteer_id && ['assigned', 'accepted', 'in_progress'].includes(String(r.status).toLowerCase())) && !selectedCatBySos[r.id] && !(r.assistance_fulfillment?.remaining_to_assign?.length > 0))}
                                        onClick={() => handleApproveAndAssignVolunteer(r.id, nearbyBySos[r.id].data.recommended_volunteer.volunteer_id, assignmentNotesBySos[r.id])}
                                        className="px-3 py-1.5 rounded-lg bg-emerald-600 text-white font-bold hover:bg-emerald-700 disabled:opacity-50 cursor-pointer"
                                      >
                                        {assigningSosVol[r.id] === nearbyBySos[r.id].data.recommended_volunteer.volunteer_id
                                          ? 'Assigning...'
                                          : 'Approve & Assign Volunteer'}
                                      </button>
                                    </div>
                                  </div>
                                ) : (nearbyBySos[r.id]?.data?.volunteers || []).length > 0 ? (
                                  <div className="p-2.5 rounded-xl bg-amber-50 border border-amber-200 text-[11px] text-amber-900 font-medium">
                                    Road routing returned unavailable for eligible volunteers. You may still review and manually assign a volunteer below.
                                  </div>
                                ) : null}

                                {(nearbyBySos[r.id]?.data?.volunteers || []).length === 0 ? (
                                  <p className="text-[11px] text-[#5B6475]">
                                    No eligible camp volunteers found within {nearbyBySos[r.id]?.data?.criteria?.radius_km ?? nearbyParams.radius_km} km.
                                    {' '}
                                    ({nearbyBySos[r.id]?.data?.criteria?.excluded_unavailable || 0} unavailable, {nearbyBySos[r.id]?.data?.criteria?.excluded_missing_coordinates || 0} missing coords, {nearbyBySos[r.id]?.data?.criteria?.excluded_outside_radius || 0} outside radius)
                                  </p>
                                ) : (
                                  <div className="space-y-1.5">
                                    {nearbyBySos[r.id].data.volunteers.map((v) => {
                                      const isSelected = selectedVolBySos[r.id] === v.volunteer_id;
                                      const hasActiveAssignment = Boolean(r.assigned_volunteer_id && ['assigned', 'accepted', 'in_progress'].includes(String(r.status).toLowerCase()))
                                        && !selectedCatBySos[r.id]
                                        && !(r.assistance_fulfillment?.remaining_to_assign?.length > 0);
                                      return (
                                        <div
                                          key={v.volunteer_id}
                                          className={`bg-white rounded-lg border px-3 py-2 flex flex-wrap items-center justify-between gap-2 ${
                                            isSelected ? 'border-blue-500 ring-1 ring-blue-200' : 'border-[#D8DEE8]'
                                          }`}
                                        >
                                          <div className="space-y-0.5">
                                            <NearbyVolunteerBadges volunteer={v} highlightRecommended={false} />
                                            <p className="text-[11px] text-[#5B6475]">
                                              {(v.current_location || v.effective_location)?.label}
                                              {' · '}Skills: {v.skills || 'General Relief'}
                                              {' · '}Phone: {v.phone || '—'}
                                              {v.route_status === 'route_unavailable' ? ' · Road route unavailable (no travel time estimate)' : ''}
                                            </p>
                                          </div>
                                          <div className="flex flex-wrap items-center gap-1.5">
                                            <button
                                              type="button"
                                              onClick={() => handleViewVolunteerDetails(v.volunteer_id, r.id)}
                                              className="inline-flex items-center gap-1 px-2 py-1 rounded-lg border border-[#D8DEE8] text-[#172033] font-semibold hover:bg-slate-50 cursor-pointer"
                                            >
                                              <Eye className="w-3 h-3" /> View Details
                                            </button>
                                            <button
                                              type="button"
                                              disabled={hasActiveAssignment}
                                              onClick={() => setSelectedVolBySos((prev) => ({
                                                ...prev,
                                                [r.id]: isSelected ? null : v.volunteer_id,
                                              }))}
                                              className={`px-2.5 py-1 rounded-lg border font-semibold disabled:opacity-50 cursor-pointer ${
                                                isSelected
                                                  ? 'bg-blue-600 text-white border-blue-600'
                                                  : 'bg-white text-blue-700 border-blue-200 hover:bg-blue-50'
                                              }`}
                                            >
                                              {isSelected ? 'Selected' : 'Select'}
                                            </button>
                                            <button
                                              type="button"
                                              disabled={Boolean(assigningSosVol[r.id]) || hasActiveAssignment}
                                              onClick={() => handleApproveAndAssignVolunteer(r.id, v.volunteer_id, assignmentNotesBySos[r.id])}
                                              className="px-2.5 py-1 rounded-lg border border-blue-200 bg-blue-50 text-blue-700 font-semibold hover:bg-blue-100 disabled:opacity-50 cursor-pointer"
                                            >
                                              {assigningSosVol[r.id] === v.volunteer_id ? 'Assigning...' : 'Approve & Assign'}
                                            </button>
                                          </div>
                                        </div>
                                      );
                                    })}

                                    {selectedVolBySos[r.id] && (() => {
                                      const picked = nearbyBySos[r.id].data.volunteers.find((v) => v.volunteer_id === selectedVolBySos[r.id]);
                                      if (!picked) return null;
                                      return (
                                        <div className="p-3 rounded-xl bg-blue-50 border border-blue-200 space-y-2 text-[11px]">
                                          <div className="flex flex-wrap items-center justify-between gap-2">
                                            <span className="font-bold text-[#172033]">
                                              Manual Selection Ready: {picked.volunteer_name || picked.name} (Rank #{picked.recommendation_rank ?? '—'})
                                            </span>
                                            <span className="font-semibold text-blue-900">
                                              Road: {picked.road_travel_time_minutes ?? '—'}m · Collection: {picked.resource_collection_time_minutes ?? '—'}m · Total Delivery: {picked.total_estimated_delivery_time_minutes ?? '—'}m
                                            </span>
                                          </div>
                                          <div className="flex flex-wrap gap-2">
                                            <input
                                              type="text"
                                              value={assignmentNotesBySos[r.id] || ''}
                                              onChange={(e) => setAssignmentNotesBySos((prev) => ({ ...prev, [r.id]: e.target.value }))}
                                              placeholder="Optional dispatch notes for the volunteer..."
                                              className="flex-1 min-w-[200px] h-8 px-3 rounded-lg border border-blue-200 bg-white text-[#172033]"
                                            />
                                            <button
                                              type="button"
                                              disabled={Boolean(assigningSosVol[r.id])}
                                              onClick={() => handleApproveAndAssignVolunteer(r.id, picked.volunteer_id, assignmentNotesBySos[r.id])}
                                              className="px-3 py-1.5 rounded-lg bg-blue-600 text-white font-bold hover:bg-blue-700 disabled:opacity-50 cursor-pointer"
                                            >
                                              {assigningSosVol[r.id] === picked.volunteer_id ? 'Assigning...' : 'Confirm & Assign Selected Volunteer'}
                                            </button>
                                          </div>
                                        </div>
                                      );
                                    })()}
                                  </div>
                                )}
                              </>
                            )}
                          </div>
                        )}
                      </div>
                    );
                  })}
                </div>
              )}
            </div>
          )}

          {/* 8. RECENT ACTIVITIES */}
          {activeSection === 'activities' && Array.isArray(activities) && (
            <div className="bg-white rounded-2xl border border-[#D8DEE8] divide-y divide-slate-100 text-xs">
              {activities.length === 0 ? (
                <AdminEmptyState title="No camp activities yet" />
              ) : (
                activities.map((a) => (
                  <div key={a.id} className="p-4 flex justify-between gap-3">
                    <span><strong className="uppercase text-[10px] text-blue-700 mr-2">{a.category}</strong>{a.summary}</span>
                    <span className="text-[#5B6475] whitespace-nowrap">{a.timestamp ? new Date(a.timestamp).toLocaleString() : '—'}</span>
                  </div>
                ))
              )}
            </div>
          )}
        </>
      )}

      {volunteerDetailState.open && (
        <div
          className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4 overflow-y-auto"
          onClick={() => setVolunteerDetailState({ open: false, loading: false, error: null, data: null, volunteerId: null, sosId: null })}
        >
          <div
            className="w-full max-w-3xl my-auto"
            onClick={(e) => e.stopPropagation()}
          >
            <CampVolunteerDetailPanel
              detailState={volunteerDetailState}
              rankedVolunteer={
                volunteerDetailState.sosId
                  ? (nearbyBySos[volunteerDetailState.sosId]?.data?.volunteers || []).find(
                      (v) => v.volunteer_id === volunteerDetailState.volunteerId
                    ) ||
                    (nearbyBySos[volunteerDetailState.sosId]?.data?.recommended_volunteer?.volunteer_id === volunteerDetailState.volunteerId
                      ? nearbyBySos[volunteerDetailState.sosId].data.recommended_volunteer
                      : null)
                  : null
              }
              onClose={() => setVolunteerDetailState({ open: false, loading: false, error: null, data: null, volunteerId: null, sosId: null })}
            />
          </div>
        </div>
      )}
    </div>
  );
}

export default CampAdminDashboardView;
