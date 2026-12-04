import React, { useEffect, useState, useCallback } from 'react';
import { api } from '../../api';
import { StatusBadge } from '../StatusBadge';
import { AdminLoadingState, AdminEmptyState, AdminBanner } from '../admin/AdminUi';
import { CampMapView } from './CampMapView';
import { CampQrPinVerificationSection } from './CampQrPinVerificationSection';
import { Home, Users, UserCheck, Package, AlertTriangle, RefreshCw, Plus, Send, Activity, ArrowUpRight } from 'lucide-react';

export function CampAdminDashboardView({ activeSection = 'overview', setActiveSection }) {
  const [overview, setOverview] = useState(null);
  const [campInfo, setCampInfo] = useState(null);
  const [occupancyData, setOccupancyData] = useState(null);
  const [volunteersData, setVolunteersData] = useState(null);
  const [resourcesData, setResourcesData] = useState(null);
  const [supplyData, setSupplyData] = useState(null);
  const [sosData, setSosData] = useState(null);
  const [activities, setActivities] = useState([]);

  const [loading, setLoading] = useState(true);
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

  const loadSection = useCallback(async () => {
    if (activeSection === 'map' || activeSection === 'attendance') {
      setLoading(false);
      return;
    }
    setLoading(true);
    setError(null);
    try {
      if (activeSection === 'overview') {
        setOverview(await api.campAdminOverview());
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
        setVolunteersData(await api.campAdminVolunteers());
      } else if (activeSection === 'resources') {
        setResourcesData(await api.campAdminResources());
      } else if (activeSection === 'requests') {
        setSupplyData(await api.campAdminSupplyRequests());
      } else if (activeSection === 'sos') {
        const qs = new URLSearchParams();
        if (sosFilters.severity) qs.set('severity', sosFilters.severity);
        if (sosFilters.status) qs.set('status', sosFilters.status);
        setSosData(await api.campAdminSosRequests(qs.toString() ? `?${qs.toString()}` : ''));
      } else if (activeSection === 'activities') {
        const res = await api.campAdminActivities();
        setActivities(res.activities || []);
      }
    } catch (err) {
      setError(err.message || 'Failed to load camp section.');
    } finally {
      setLoading(false);
    }
  }, [activeSection, sosFilters]);

  useEffect(() => {
    loadSection();
  }, [loadSection]);

  if (activeSection === 'map') return <CampMapView onNavigateSection={setActiveSection} />;
  if (activeSection === 'attendance') return <CampQrPinVerificationSection />;

  return (
    <div className="space-y-5">
      <AdminBanner error={error} success={success} onDismiss={() => { setError(null); setSuccess(null); }} />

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
                  { label: 'Relevant Pending SOS', value: overview.metrics.relevant_pending_sos, sub: 'Near camp area (view-only)', icon: AlertTriangle, nav: 'sos' },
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
                            <td className="px-3 py-2.5">{v.active_attendance ? <StatusBadge status="in_progress" label={v.active_attendance.status_label} /> : 'Not checked in'}</td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                )}
              </div>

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
                      <tr><th className="px-3 py-2">Item</th><th className="px-3 py-2">Category</th><th className="px-3 py-2">Quantity</th><th className="px-3 py-2">Alert</th></tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                      {resourcesData.inventories.map((inv) => (
                        <tr key={inv.id}>
                          <td className="px-3 py-2.5 font-bold text-[#172033]">{inv.item_name}</td>
                          <td className="px-3 py-2.5 capitalize">{inv.category}</td>
                          <td className="px-3 py-2.5 font-bold">{inv.quantity} {inv.unit}</td>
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

          {/* 7. SOS MONITORING (VIEW ONLY) */}
          {activeSection === 'sos' && sosData && (
            <div className="space-y-4 text-xs">
              <div className="bg-white rounded-2xl border border-[#D8DEE8] p-4 flex flex-wrap gap-3">
                <select value={sosFilters.severity} onChange={(e) => setSosFilters({ ...sosFilters, severity: e.target.value })} className="h-9 px-3 rounded-xl border border-[#D8DEE8] bg-white">
                  <option value="">All Relevant Severities</option>
                  <option value="critical">Critical</option>
                  <option value="high">High</option>
                  <option value="medium">Medium</option>
                  <option value="low">Low</option>
                </select>
                <select value={sosFilters.status} onChange={(e) => setSosFilters({ ...sosFilters, status: e.target.value })} className="h-9 px-3 rounded-xl border border-[#D8DEE8] bg-white">
                  <option value="">All Statuses</option>
                  <option value="pending">Pending</option>
                  <option value="assigned">Assigned</option>
                  <option value="in_progress">In Progress</option>
                  <option value="completed">Completed</option>
                </select>
              </div>

              {sosData.sos_requests?.length === 0 ? (
                <AdminEmptyState title="No relevant SOS requests in camp zone" />
              ) : (
                <div className="space-y-3">
                  {sosData.sos_requests.map((r) => (
                    <div key={r.id} className="bg-white rounded-2xl border border-[#D8DEE8] p-4 space-y-2">
                      <div className="flex flex-wrap justify-between items-center gap-2">
                        <div className="flex items-center gap-2">
                          <span className="font-bold text-sm text-[#172033]">{r.request_number}</span>
                          <StatusBadge status={r.priority} />
                          <StatusBadge status={r.status} />
                        </div>
                        <span className="text-[#5B6475]">{r.distance_km !== null ? `${r.distance_km} km from camp · ` : ''}{r.people_affected} affected</span>
                      </div>
                      <p className="text-[#172033]">{r.location_name || 'GPS Distress'} — {r.description || r.request_type}</p>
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
                    </div>
                  ))}
                </div>
              )}
            </div>
          )}

          {/* 8. RECENT ACTIVITIES */}
          {activeSection === 'activities' && (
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
    </div>
  );
}

export default CampAdminDashboardView;
