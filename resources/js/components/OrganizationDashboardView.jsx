import React, { useCallback, useEffect, useState } from 'react';
import { api } from '../api';
import { StatusBadge } from './StatusBadge';
import { OrgReliefCampsSection } from './organization/OrgReliefCampsSection';
import { OrgCampAdminsSection } from './organization/OrgCampAdminsSection';
import { OrgVolunteerManagementSection } from './organization/OrgVolunteerManagementSection';
import { OrgSosRescueSection } from './organization/OrgSosRescueSection';
import { OrgResourceInventorySection } from './organization/OrgResourceInventorySection';
import { OrgCampSupplyRequestsSection } from './organization/OrgCampSupplyRequestsSection';
import { OrgReportsSection } from './organization/OrgReportsSection';
import { OrgProfileSettingsSection } from './organization/OrgProfileSettingsSection';
import {
  AlertTriangle,
  Box,
  Building2,
  ClipboardList,
  HeartHandshake,
  Home,
  LifeBuoy,
  RefreshCw,
  ShieldCheck,
  Users,
  X,
} from 'lucide-react';

const orgDashboardMemoryCache = {};

export function OrganizationDashboardView({
  activeSection: propActiveSection,
  setActiveSection: propSetActiveSection,
}) {
  const [currentUser] = useState(() => {
    try {
      const stored = localStorage.getItem('auth_user');
      return stored ? JSON.parse(stored) : null;
    } catch {
      return null;
    }
  });

  const [availableOrgs, setAvailableOrgs] = useState([]);
  const [selectedOrgId, setSelectedOrgId] = useState(() => {
    try {
      const stored = localStorage.getItem('auth_user');
      const u = stored ? JSON.parse(stored) : null;
      return u?.organization_id || 1;
    } catch {
      return 1;
    }
  });

  const [localActiveSection, setLocalActiveSection] = useState('overview');
  const activeSection = propActiveSection || localActiveSection;
  const setActiveSection = propSetActiveSection || setLocalActiveSection;
  const cacheKey = `${currentUser?.id || 'guest'}:${selectedOrgId}`;
  const initialCached = orgDashboardMemoryCache[cacheKey] || null;

  const [loading, setLoading] = useState(!initialCached);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState(null);
  const [dashboardData, setDashboardData] = useState(initialCached);

  // Modals for staff activity, stock, dispatch, capacity expansion, and detail inspection
  const [selectedVolunteer, setSelectedVolunteer] = useState(null);
  const [volunteerActivity, setVolunteerActivity] = useState('');
  const [volunteerStatus, setVolunteerStatus] = useState('assigned');
  const [savingVolunteer, setSavingVolunteer] = useState(false);

  const [selectedResource, setSelectedResource] = useState(null);
  const [newStockQty, setNewStockQty] = useState('');
  const [savingResource, setSavingResource] = useState(false);

  const [showAddResourceModal, setShowAddResourceModal] = useState(false);
  const [newResourceData, setNewResourceData] = useState({
    item_name: '',
    category: 'Food & Nutrition',
    quantity_available: 100,
    unit: 'units',
    warehouse_location: '',
  });
  const [savingNewResource, setSavingNewResource] = useState(false);

  const [showShelterRequestModal, setShowShelterRequestModal] = useState(false);
  const [shelterRequestData, setShelterRequestData] = useState({
    request_type: 'shelter_expansion',
    shelter_id: '',
    shelter_name: '',
    requested_capacity: 50,
    area: '',
    reason: '',
    contact_person: '',
    contact_phone: '',
  });
  const [savingShelterRequest, setSavingShelterRequest] = useState(false);

  const [showDispatchModal, setShowDispatchModal] = useState(false);
  const [dispatchData, setDispatchData] = useState({
    request_id: '',
    resource_id: '',
    quantity_distributed: 10,
    distributed_by_volunteer_id: '',
    delivery_status: 'in_progress',
    notes: '',
  });
  const [savingDispatch, setSavingDispatch] = useState(false);

  const [campDetailState, setCampDetailState] = useState({ open: false, loading: false, error: null, data: null });
  const [volunteerDetailState, setVolunteerDetailState] = useState({ open: false, loading: false, error: null, data: null });

  const loadDashboard = useCallback(async (orgId = selectedOrgId) => {
    const key = `${currentUser?.id || 'guest'}:${orgId}`;
    try {
      setError(null);
      const data = await api.getOrganizationDashboard(orgId);
      orgDashboardMemoryCache[key] = data;
      setDashboardData(data);
    } catch (err) {
      setError(err?.message || 'Failed to load organization dashboard data.');
    } finally {
      setLoading(false);
      setRefreshing(false);
    }
  }, [currentUser?.id, selectedOrgId]);

  useEffect(() => {
    let active = true;
    if (currentUser?.role === 'admin') {
      api.getOrganizations()
        .then((orgs) => {
          if (active && Array.isArray(orgs) && orgs.length > 0) {
            setAvailableOrgs(orgs);
          }
        })
        .catch(() => {});
    }
    const key = `${currentUser?.id || 'guest'}:${selectedOrgId}`;
    api.getOrganizationDashboard(selectedOrgId)
      .then((data) => {
        if (!active) return;
        orgDashboardMemoryCache[key] = data;
        setDashboardData(data);
        setError(null);
      })
      .catch((err) => {
        if (active) setError(err?.message || 'Failed to load organization dashboard data.');
      })
      .finally(() => {
        if (active) {
          setLoading(false);
          setRefreshing(false);
        }
      });
    return () => {
      active = false;
    };
  }, [currentUser?.id, currentUser?.role, selectedOrgId]);

  const handleRefresh = () => {
    setRefreshing(true);
    void loadDashboard(selectedOrgId);
  };

  const openCampDetailModal = async (shelterId) => {
    setCampDetailState({ open: true, loading: true, error: null, data: null });
    try {
      const res = await api.getOrganizationCampDetail(shelterId, currentUser?.role === 'admin' ? selectedOrgId : undefined);
      setCampDetailState({ open: true, loading: false, error: null, data: res });
    } catch (err) {
      setCampDetailState({ open: true, loading: false, error: err?.message || 'Unable to load camp details.', data: null });
    }
  };

  const openVolunteerDetailModal = async (volunteerId) => {
    setVolunteerDetailState({ open: true, loading: true, error: null, data: null });
    try {
      const res = await api.getOrganizationVolunteerDetail(volunteerId, currentUser?.role === 'admin' ? selectedOrgId : undefined);
      setVolunteerDetailState({ open: true, loading: false, error: null, data: res });
    } catch (err) {
      setVolunteerDetailState({ open: true, loading: false, error: err?.message || 'Unable to load volunteer details.', data: null });
    }
  };

  const handleAssignVolunteer = async (e) => {
    e.preventDefault();
    if (!selectedVolunteer || !volunteerActivity.trim()) return;
    setSavingVolunteer(true);
    try {
      await api.assignVolunteer(selectedVolunteer.volunteer_id, {
        activity: volunteerActivity.trim(),
        status: volunteerStatus,
      });
      setSelectedVolunteer(null);
      setVolunteerActivity('');
      await loadDashboard(selectedOrgId);
    } catch (err) {
      alert(err.message || 'Failed to update volunteer duty');
    } finally {
      setSavingVolunteer(false);
    }
  };

  const handleUpdateStock = async (e) => {
    e.preventDefault();
    if (!selectedResource || newStockQty === '') return;
    setSavingResource(true);
    try {
      await api.updateOrgResource(selectedResource.resource_id, {
        quantity_available: parseInt(newStockQty, 10),
      });
      setSelectedResource(null);
      setNewStockQty('');
      await loadDashboard(selectedOrgId);
    } catch (err) {
      alert(err.message || 'Failed to update stock');
    } finally {
      setSavingResource(false);
    }
  };

  const handleCreateResource = async (e) => {
    e.preventDefault();
    if (!newResourceData.item_name.trim()) return;
    setSavingNewResource(true);
    try {
      await api.createOrgResource({
        ...newResourceData,
        quantity_available: parseInt(newResourceData.quantity_available, 10) || 0,
        warehouse_location: newResourceData.warehouse_location.trim() || `${dashboardData?.organization?.name || 'Central'} Depot`,
      });
      setShowAddResourceModal(false);
      setNewResourceData({
        item_name: '',
        category: 'Food & Nutrition',
        quantity_available: 100,
        unit: 'units',
        warehouse_location: '',
      });
      await loadDashboard(selectedOrgId);
    } catch (err) {
      alert(err.message || 'Failed to register resource');
    } finally {
      setSavingNewResource(false);
    }
  };

  const handleCreateShelterRequest = async (e) => {
    e.preventDefault();
    setSavingShelterRequest(true);
    try {
      await api.requestShelterCapacity({
        ...shelterRequestData,
        area: shelterRequestData.area || dashboardData?.organization?.area || 'District Sector',
        shelter_id: shelterRequestData.shelter_id ? parseInt(shelterRequestData.shelter_id, 10) : null,
        requested_capacity: parseInt(shelterRequestData.requested_capacity, 10) || 50,
        contact_person: shelterRequestData.contact_person || currentUser?.name || 'Organization Coordinator',
      });
      setShowShelterRequestModal(false);
      setShelterRequestData({
        request_type: 'shelter_expansion',
        shelter_id: '',
        shelter_name: '',
        requested_capacity: 50,
        area: '',
        reason: '',
        contact_person: '',
        contact_phone: '',
      });
      await loadDashboard(selectedOrgId);
    } catch (err) {
      alert(err.message || 'Failed to submit capacity request');
    } finally {
      setSavingShelterRequest(false);
    }
  };

  const handleCreateDispatch = async (e) => {
    e.preventDefault();
    if (!dispatchData.resource_id) return;
    setSavingDispatch(true);
    try {
      await api.createDispatch({
        ...dispatchData,
        request_id: dispatchData.request_id.trim() || `REQ-${Date.now().toString().slice(-4)}`,
        resource_id: parseInt(dispatchData.resource_id, 10),
        quantity_distributed: parseInt(dispatchData.quantity_distributed, 10) || 1,
        distributed_by_volunteer_id: dispatchData.distributed_by_volunteer_id
          ? parseInt(dispatchData.distributed_by_volunteer_id, 10)
          : null,
      });
      setShowDispatchModal(false);
      setDispatchData({
        request_id: '',
        resource_id: '',
        quantity_distributed: 10,
        distributed_by_volunteer_id: '',
        delivery_status: 'in_progress',
        notes: '',
      });
      await loadDashboard(selectedOrgId);
    } catch (err) {
      alert(err.message || 'Failed to log distribution dispatch');
    } finally {
      setSavingDispatch(false);
    }
  };

  if (loading) {
    return (
      <div className="flex flex-col items-center justify-center min-h-[420px] text-center p-8 bg-white rounded-2xl border border-[#D8DEE8] shadow-xs">
        <RefreshCw className="w-8 h-8 text-[#1D4ED8] animate-spin mb-3" />
        <h3 className="text-base font-bold text-[#172033]">Loading Organization Command Hub</h3>
        <p className="text-xs text-[#5B6475] mt-1">Syncing scoped camps, volunteers, SOS queue, and supply inventory...</p>
      </div>
    );
  }

  if (error || !dashboardData) {
    return (
      <div className="p-8 bg-white rounded-2xl border border-rose-200 shadow-xs text-center max-w-lg mx-auto my-12">
        <AlertTriangle className="w-10 h-10 text-rose-600 mx-auto mb-3" />
        <h3 className="text-lg font-bold text-[#172033]">Unable to Load Organization Hub</h3>
        <p className="text-xs text-[#5B6475] mt-1.5 mb-5">{error || 'Data unavailable.'}</p>
        <button
          type="button"
          onClick={handleRefresh}
          className="px-4 py-2 bg-[#1D4ED8] hover:bg-[#1E40AF] text-white text-xs font-semibold rounded-lg cursor-pointer"
        >
          Try Again
        </button>
      </div>
    );
  }

  const organization = dashboardData.organization || {};
  const statistics = dashboardData.statistics || {};
  const inventory = dashboardData.inventory || { low_stock_count: 0, all_items: [] };
  const campInventories = dashboardData.camp_inventories || [];
  const volunteers = dashboardData.volunteers || { available: 0, total: 0, roster: [] };
  const campsAndShelters = dashboardData.camps_and_shelters || dashboardData.shelters || {
    total_camps: 0,
    available_spaces: 0,
    shelters: [],
  };
  const distributions = dashboardData.distributions || { total_distributions: 0, recent_ledger: [] };

  const overviewStatCards = [
    {
      label: 'Total Relief Camps',
      value: statistics.total_relief_camps ?? campsAndShelters.total_camps ?? 0,
      sub: `${campsAndShelters.available_spaces ?? 0} spaces available`,
      icon: Home,
      color: 'text-teal-600',
      bg: 'bg-teal-50',
      target: 'camps',
    },
    {
      label: 'Total Camp Admins',
      value: statistics.total_camp_admins ?? 0,
      sub: 'Assigned to org camps',
      icon: Users,
      color: 'text-blue-600',
      bg: 'bg-blue-50',
      target: 'camp_admins',
    },
    {
      label: 'Total Volunteers',
      value: statistics.total_volunteers ?? volunteers.total ?? 0,
      sub: 'Organization roster',
      icon: HeartHandshake,
      color: 'text-purple-600',
      bg: 'bg-purple-50',
      target: 'volunteers',
    },
    {
      label: 'Available Volunteers',
      value: statistics.available_volunteers ?? volunteers.available ?? 0,
      sub: 'Ready for dispatch',
      icon: ShieldCheck,
      color: 'text-emerald-600',
      bg: 'bg-emerald-50',
      target: 'volunteers',
    },
    {
      label: 'Active SOS Requests',
      value: statistics.active_sos_requests ?? 0,
      sub: 'Requiring rescue or aid',
      icon: LifeBuoy,
      color: 'text-rose-600',
      bg: 'bg-rose-50',
      target: 'sos_rescue',
    },
    {
      label: 'Active Rescue Assignments',
      value: statistics.active_rescue_assignments ?? 0,
      sub: 'Assigned / in-progress duties',
      icon: AlertTriangle,
      color: 'text-amber-600',
      bg: 'bg-amber-50',
      target: 'sos_rescue',
    },
    {
      label: 'Pending Supply Requests',
      value: statistics.pending_supply_requests ?? 0,
      sub: 'Awaiting approval or fulfillment',
      icon: ClipboardList,
      color: 'text-orange-600',
      bg: 'bg-orange-50',
      target: 'supply_requests',
    },
    {
      label: 'Available Relief Resources',
      value: (statistics.available_resources ?? 0).toLocaleString(),
      sub: 'Warehouse units in stock',
      icon: Box,
      color: 'text-indigo-600',
      bg: 'bg-indigo-50',
      target: 'inventory',
    },
  ];

  return (
    <div className="space-y-6">
      {currentUser?.role === 'admin' && (
        <div className="bg-blue-50 border border-blue-200 rounded-2xl p-4 flex flex-wrap items-center justify-between gap-3">
          <span className="text-xs font-bold text-blue-950">Administrator View — Active Organization:</span>
          <select
            value={selectedOrgId}
            onChange={(e) => setSelectedOrgId(Number(e.target.value))}
            className="bg-white border border-blue-300 text-blue-900 font-semibold rounded-xl px-3 py-1.5 text-xs"
          >
            {(availableOrgs.length > 0 ? availableOrgs : [organization]).map((org) => (
              <option key={org.id} value={org.id}>{org.name}</option>
            ))}
          </select>
        </div>
      )}

      {/* Compact Organization Hub Header */}
      <div className="bg-white rounded-2xl border border-[#D8DEE8] p-4 sm:p-5 shadow-xs flex flex-wrap items-center justify-between gap-3">
        <div className="flex items-center gap-3">
          <div className="w-10 h-10 rounded-xl bg-blue-600 flex items-center justify-center text-white shrink-0">
            <Building2 className="w-5 h-5" />
          </div>
          <div>
            <div className="flex flex-wrap items-center gap-2">
              <h1 className="text-base font-bold text-[#172033]">{organization.name}</h1>
              <span className="uppercase text-[10px] font-bold px-2 py-0.5 bg-blue-50 text-blue-700 rounded border border-blue-200">
                {organization.type}
              </span>
              <StatusBadge status={organization.status || 'active'} />
            </div>
            <p className="text-xs text-[#5B6475] mt-0.5">
              Area: <strong className="text-[#172033]">{organization.area}</strong> · Reg:{' '}
              <span className="font-mono">{organization.registration_number}</span>
            </p>
          </div>
        </div>

        <button
          type="button"
          onClick={handleRefresh}
          disabled={refreshing}
          className="inline-flex items-center gap-1.5 h-9 px-3.5 rounded-xl border border-[#D8DEE8] bg-slate-50 hover:bg-slate-100 text-xs font-semibold text-[#172033] cursor-pointer"
        >
          <RefreshCw className={`w-3.5 h-3.5 ${refreshing ? 'animate-spin' : ''}`} />
          <span>{refreshing ? 'Refreshing...' : 'Refresh Hub'}</span>
        </button>
      </div>

      {/* 1. DASHBOARD OVERVIEW (Compact 8 Stat Cards) */}
      {activeSection === 'overview' && (
        <section className="space-y-5">
          <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
            {overviewStatCards.map((card) => {
              const Icon = card.icon;
              return (
                <button
                  key={card.label}
                  type="button"
                  onClick={() => setActiveSection(card.target)}
                  className="text-left bg-white rounded-2xl border border-[#D8DEE8] p-4 shadow-xs hover:border-blue-400 transition cursor-pointer flex flex-col justify-between"
                >
                  <div className="flex items-center justify-between gap-2">
                    <span className="text-xs font-medium text-[#5B6475]">{card.label}</span>
                    <div className={`p-1.5 rounded-lg ${card.bg} shrink-0`}>
                      <Icon className={`w-4 h-4 ${card.color}`} />
                    </div>
                  </div>
                  <div className="mt-3">
                    <div className="text-2xl font-extrabold text-[#172033] tracking-tight">{card.value}</div>
                    <div className="text-[11px] text-[#5B6475] mt-0.5">{card.sub}</div>
                  </div>
                </button>
              );
            })}
          </div>

          {/* Concise Operational Snapshots */}
          <div className="grid grid-cols-1 lg:grid-cols-2 gap-4 text-xs">
            <div className="bg-white rounded-2xl border border-[#D8DEE8] p-4 space-y-3">
              <div className="flex items-center justify-between pb-2 border-b border-gray-100">
                <h2 className="font-bold text-[#172033] flex items-center gap-1.5">
                  <Home className="w-4 h-4 text-teal-600" /> Camp Capacity Snapshot
                </h2>
                <button
                  type="button"
                  onClick={() => setActiveSection('camps')}
                  className="text-blue-600 font-semibold hover:underline cursor-pointer"
                >
                  Manage Camps
                </button>
              </div>
              {(campsAndShelters.shelters || []).length === 0 ? (
                <p className="text-[#5B6475] py-3">No organization camps registered yet.</p>
              ) : (
                <div className="space-y-2.5">
                  {(campsAndShelters.shelters || []).slice(0, 4).map((s) => {
                    const pct = Math.min(100, Math.round((s.current_occupancy / (s.capacity || 1)) * 100));
                    return (
                      <div key={s.shelter_id} className="space-y-1">
                        <div className="flex items-center justify-between">
                          <span className="font-semibold text-[#172033]">{s.shelter_name}</span>
                          <span className="text-[#5B6475]">{s.current_occupancy}/{s.capacity} ({pct}%)</span>
                        </div>
                        <div className="w-full h-1.5 rounded-full bg-slate-100 overflow-hidden">
                          <div
                            className={`h-full ${pct >= 100 ? 'bg-rose-600' : pct >= 80 ? 'bg-amber-500' : 'bg-teal-600'}`}
                            style={{ width: `${pct}%` }}
                          />
                        </div>
                      </div>
                    );
                  })}
                </div>
              )}
            </div>

            <div className="bg-white rounded-2xl border border-[#D8DEE8] p-4 space-y-3">
              <div className="flex items-center justify-between pb-2 border-b border-gray-100">
                <h2 className="font-bold text-[#172033] flex items-center gap-1.5">
                  <LifeBuoy className="w-4 h-4 text-rose-600" /> Quick Dispatch &amp; Approvals
                </h2>
              </div>
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                <button
                  type="button"
                  onClick={() => setActiveSection('sos_rescue')}
                  className="p-3 rounded-xl border border-rose-200 bg-rose-50/70 hover:bg-rose-50 text-left cursor-pointer"
                >
                  <p className="font-bold text-rose-900">SOS &amp; Rescue Queue</p>
                  <p className="text-[11px] text-rose-700 mt-0.5">
                    {statistics.active_sos_requests ?? 0} active SOS · {statistics.active_rescue_assignments ?? 0} active assignments
                  </p>
                </button>
                <button
                  type="button"
                  onClick={() => setActiveSection('supply_requests')}
                  className="p-3 rounded-xl border border-amber-200 bg-amber-50/70 hover:bg-amber-50 text-left cursor-pointer"
                >
                  <p className="font-bold text-amber-900">Camp Supply Requests</p>
                  <p className="text-[11px] text-amber-800 mt-0.5">
                    {statistics.pending_supply_requests ?? 0} pending review &amp; fulfillment
                  </p>
                </button>
                <button
                  type="button"
                  onClick={() => setActiveSection('volunteers')}
                  className="p-3 rounded-xl border border-purple-200 bg-purple-50/70 hover:bg-purple-50 text-left cursor-pointer"
                >
                  <p className="font-bold text-purple-900">Volunteer Roster</p>
                  <p className="text-[11px] text-purple-700 mt-0.5">
                    {statistics.available_volunteers ?? 0} available of {statistics.total_volunteers ?? 0} registered
                  </p>
                </button>
                <button
                  type="button"
                  onClick={() => setActiveSection('reports')}
                  className="p-3 rounded-xl border border-blue-200 bg-blue-50/70 hover:bg-blue-50 text-left cursor-pointer"
                >
                  <p className="font-bold text-blue-900">Reports &amp; Analytics</p>
                  <p className="text-[11px] text-blue-700 mt-0.5">
                    Occupancy, SOS, volunteer &amp; distribution reports
                  </p>
                </button>
              </div>
            </div>
          </div>
        </section>
      )}

      {/* 2. RELIEF CAMPS */}
      {activeSection === 'camps' && (
        <OrgReliefCampsSection
          dashboardData={dashboardData}
          onOpenCampDetail={openCampDetailModal}
          onOpenCapacityRequest={() => {
            setShelterRequestData((prev) => ({
              ...prev,
              request_type: 'shelter_expansion',
              area: organization.area || '',
              shelter_id: campsAndShelters.shelters[0]?.shelter_id || '',
              shelter_name: campsAndShelters.shelters[0]?.shelter_name || '',
            }));
            setShowShelterRequestModal(true);
          }}
          onUpdated={() => loadDashboard(selectedOrgId)}
        />
      )}

      {/* 3. CAMP ADMIN MANAGEMENT */}
      {activeSection === 'camp_admins' && (
        <OrgCampAdminsSection
          onOpenCampDetail={openCampDetailModal}
          onUpdated={() => loadDashboard(selectedOrgId)}
        />
      )}

      {/* 4. VOLUNTEER MANAGEMENT */}
      {activeSection === 'volunteers' && (
        <OrgVolunteerManagementSection
          volunteersSummary={volunteers}
          camps={campsAndShelters.shelters || []}
          onOpenVolunteerDetail={openVolunteerDetailModal}
          onOpenActivityModal={(vol) => {
            setSelectedVolunteer(vol);
            setVolunteerActivity(vol.current_activity || '');
            setVolunteerStatus(vol.assignment_status || 'assigned');
          }}
          onUpdated={() => loadDashboard(selectedOrgId)}
        />
      )}

      {/* 5. SOS & RESCUE COORDINATION */}
      {activeSection === 'sos_rescue' && (
        <OrgSosRescueSection onUpdated={() => loadDashboard(selectedOrgId)} />
      )}

      {/* 6. RESOURCE & INVENTORY MANAGEMENT */}
      {activeSection === 'inventory' && (
        <OrgResourceInventorySection
          inventory={inventory}
          campInventories={campInventories}
          distributions={distributions}
          shelters={campsAndShelters.shelters || []}
          onAddResource={() => setShowAddResourceModal(true)}
          onEditResource={(item) => {
            setSelectedResource(item);
            setNewStockQty(String(item.quantity_available));
          }}
          onOpenDispatch={() => {
            setDispatchData({
              request_id: '',
              resource_id: inventory.all_items[0]?.resource_id || '',
              quantity_distributed: 10,
              distributed_by_volunteer_id: volunteers.roster[0]?.volunteer_id || '',
              delivery_status: 'in_progress',
              notes: 'Organization supply dispatch',
            });
            setShowDispatchModal(true);
          }}
        />
      )}

      {/* 7. SUPPLY REQUESTS */}
      {activeSection === 'supply_requests' && (
        <OrgCampSupplyRequestsSection
          currentUser={currentUser}
          onSupplyUpdated={() => loadDashboard(selectedOrgId)}
        />
      )}

      {/* 8. REPORTS & ANALYTICS */}
      {activeSection === 'reports' && <OrgReportsSection />}

      {/* 9. PROFILE & SETTINGS */}
      {activeSection === 'profile' && (
        <OrgProfileSettingsSection onUpdated={() => loadDashboard(selectedOrgId)} />
      )}

      {/* MODAL: Update Volunteer Duty Activity */}
      {selectedVolunteer && (
        <div className="fixed inset-0 z-50 bg-black/40 backdrop-blur-xs flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl border border-gray-200 text-xs">
            <h3 className="text-base font-bold text-[#172033]">Update Duty: {selectedVolunteer.name}</h3>
            <p className="text-[#5B6475] mt-1">{selectedVolunteer.skills}</p>
            <form onSubmit={handleAssignVolunteer} className="mt-4 space-y-3">
              <div>
                <label className="block font-semibold text-[#172033] mb-1">Activity Description *</label>
                <input
                  type="text"
                  required
                  value={volunteerActivity}
                  onChange={(e) => setVolunteerActivity(e.target.value)}
                  className="w-full h-9 px-3 rounded-lg border border-gray-300"
                />
              </div>
              <div>
                <label className="block font-semibold text-[#172033] mb-1">Status</label>
                <select
                  value={volunteerStatus}
                  onChange={(e) => setVolunteerStatus(e.target.value)}
                  className="w-full h-9 px-3 rounded-lg border border-gray-300 bg-white"
                >
                  <option value="assigned">Assigned</option>
                  <option value="on_duty">On Duty</option>
                  <option value="completed">Completed</option>
                  <option value="available">Available</option>
                </select>
              </div>
              <div className="flex justify-end gap-2 pt-2 border-t border-gray-100">
                <button type="button" onClick={() => setSelectedVolunteer(null)} className="px-3.5 py-1.5 rounded-lg border border-gray-300 font-medium cursor-pointer">
                  Cancel
                </button>
                <button type="submit" disabled={savingVolunteer} className="px-4 py-1.5 rounded-lg bg-[#1D4ED8] text-white font-semibold cursor-pointer">
                  {savingVolunteer ? 'Saving...' : 'Save Duty'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* MODAL: Update Stock */}
      {selectedResource && (
        <div className="fixed inset-0 z-50 bg-black/40 backdrop-blur-xs flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl max-w-sm w-full p-6 shadow-xl border border-gray-200 text-xs">
            <h3 className="text-base font-bold text-[#172033]">Update Stock: {selectedResource.item_name}</h3>
            <form onSubmit={handleUpdateStock} className="mt-4 space-y-3">
              <div>
                <label className="block font-semibold text-[#172033] mb-1">Quantity Available ({selectedResource.unit})</label>
                <input
                  type="number"
                  min="0"
                  required
                  value={newStockQty}
                  onChange={(e) => setNewStockQty(e.target.value)}
                  className="w-full h-9 px-3 rounded-lg border border-gray-300 font-mono font-bold"
                />
              </div>
              <div className="flex justify-end gap-2 pt-2 border-t border-gray-100">
                <button type="button" onClick={() => setSelectedResource(null)} className="px-3.5 py-1.5 rounded-lg border border-gray-300 font-medium cursor-pointer">
                  Cancel
                </button>
                <button type="submit" disabled={savingResource} className="px-4 py-1.5 rounded-lg bg-[#1D4ED8] text-white font-semibold cursor-pointer">
                  {savingResource ? 'Updating...' : 'Save Stock'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* MODAL: Add Warehouse Resource */}
      {showAddResourceModal && (
        <div className="fixed inset-0 z-50 bg-black/40 backdrop-blur-xs flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl border border-gray-200 text-xs">
            <h3 className="text-base font-bold text-[#172033]">Add Relief Supply Item</h3>
            <form onSubmit={handleCreateResource} className="mt-4 space-y-3">
              <div>
                <label className="block font-semibold text-[#172033] mb-1">Item Name *</label>
                <input
                  required
                  value={newResourceData.item_name}
                  onChange={(e) => setNewResourceData({ ...newResourceData, item_name: e.target.value })}
                  className="w-full h-9 px-3 rounded-lg border border-gray-300"
                />
              </div>
              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block font-semibold text-[#172033] mb-1">Category *</label>
                  <select
                    value={newResourceData.category}
                    onChange={(e) => setNewResourceData({ ...newResourceData, category: e.target.value })}
                    className="w-full h-9 px-2.5 rounded-lg border border-gray-300 bg-white"
                  >
                    <option value="Food & Nutrition">Food &amp; Nutrition</option>
                    <option value="Water & Hydration">Water &amp; Hydration</option>
                    <option value="First Aid">First Aid</option>
                    <option value="Medical Supplies">Medical Supplies</option>
                    <option value="Bedding & Blankets">Bedding &amp; Blankets</option>
                    <option value="General Supplies">General Supplies</option>
                  </select>
                </div>
                <div>
                  <label className="block font-semibold text-[#172033] mb-1">Unit *</label>
                  <input
                    required
                    value={newResourceData.unit}
                    onChange={(e) => setNewResourceData({ ...newResourceData, unit: e.target.value })}
                    className="w-full h-9 px-3 rounded-lg border border-gray-300"
                  />
                </div>
              </div>
              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block font-semibold text-[#172033] mb-1">Quantity *</label>
                  <input
                    type="number"
                    min="0"
                    required
                    value={newResourceData.quantity_available}
                    onChange={(e) => setNewResourceData({ ...newResourceData, quantity_available: e.target.value })}
                    className="w-full h-9 px-3 rounded-lg border border-gray-300"
                  />
                </div>
                <div>
                  <label className="block font-semibold text-[#172033] mb-1">Warehouse Location</label>
                  <input
                    value={newResourceData.warehouse_location}
                    onChange={(e) => setNewResourceData({ ...newResourceData, warehouse_location: e.target.value })}
                    placeholder="Central Depot"
                    className="w-full h-9 px-3 rounded-lg border border-gray-300"
                  />
                </div>
              </div>
              <div className="flex justify-end gap-2 pt-2 border-t border-gray-100">
                <button type="button" onClick={() => setShowAddResourceModal(false)} className="px-3.5 py-1.5 rounded-lg border border-gray-300 font-medium cursor-pointer">
                  Cancel
                </button>
                <button type="submit" disabled={savingNewResource} className="px-4 py-1.5 rounded-lg bg-indigo-600 text-white font-semibold cursor-pointer">
                  {savingNewResource ? 'Saving...' : 'Add Resource'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* MODAL: Log Distribution Dispatch */}
      {showDispatchModal && (
        <div className="fixed inset-0 z-50 bg-black/40 backdrop-blur-xs flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl border border-gray-200 text-xs">
            <h3 className="text-base font-bold text-[#172033]">Log Resource Movement / Dispatch</h3>
            <form onSubmit={handleCreateDispatch} className="mt-4 space-y-3">
              <div>
                <label className="block font-semibold text-[#172033] mb-1">Reference ID *</label>
                <input
                  required
                  value={dispatchData.request_id}
                  onChange={(e) => setDispatchData({ ...dispatchData, request_id: e.target.value })}
                  placeholder="REQ-2026-001"
                  className="w-full h-9 px-3 rounded-lg border border-gray-300"
                />
              </div>
              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block font-semibold text-[#172033] mb-1">Resource *</label>
                  <select
                    required
                    value={dispatchData.resource_id}
                    onChange={(e) => setDispatchData({ ...dispatchData, resource_id: e.target.value })}
                    className="w-full h-9 px-2.5 rounded-lg border border-gray-300 bg-white"
                  >
                    <option value="">-- Choose --</option>
                    {inventory.all_items.map((r) => (
                      <option key={r.resource_id} value={r.resource_id}>{r.item_name} ({r.quantity_available})</option>
                    ))}
                  </select>
                </div>
                <div>
                  <label className="block font-semibold text-[#172033] mb-1">Quantity *</label>
                  <input
                    type="number"
                    min="1"
                    required
                    value={dispatchData.quantity_distributed}
                    onChange={(e) => setDispatchData({ ...dispatchData, quantity_distributed: e.target.value })}
                    className="w-full h-9 px-3 rounded-lg border border-gray-300"
                  />
                </div>
              </div>
              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block font-semibold text-[#172033] mb-1">Volunteer</label>
                  <select
                    value={dispatchData.distributed_by_volunteer_id}
                    onChange={(e) => setDispatchData({ ...dispatchData, distributed_by_volunteer_id: e.target.value })}
                    className="w-full h-9 px-2.5 rounded-lg border border-gray-300 bg-white"
                  >
                    <option value="">Direct Transfer</option>
                    {volunteers.roster.map((v) => (
                      <option key={v.volunteer_id} value={v.volunteer_id}>{v.name}</option>
                    ))}
                  </select>
                </div>
                <div>
                  <label className="block font-semibold text-[#172033] mb-1">Delivery Status</label>
                  <select
                    value={dispatchData.delivery_status}
                    onChange={(e) => setDispatchData({ ...dispatchData, delivery_status: e.target.value })}
                    className="w-full h-9 px-2.5 rounded-lg border border-gray-300 bg-white"
                  >
                    <option value="in_progress">In Progress</option>
                    <option value="pending">Pending</option>
                    <option value="completed">Completed</option>
                  </select>
                </div>
              </div>
              <div>
                <label className="block font-semibold text-[#172033] mb-1">Notes</label>
                <input
                  value={dispatchData.notes}
                  onChange={(e) => setDispatchData({ ...dispatchData, notes: e.target.value })}
                  className="w-full h-9 px-3 rounded-lg border border-gray-300"
                />
              </div>
              <div className="flex justify-end gap-2 pt-2 border-t border-gray-100">
                <button type="button" onClick={() => setShowDispatchModal(false)} className="px-3.5 py-1.5 rounded-lg border border-gray-300 font-medium cursor-pointer">
                  Cancel
                </button>
                <button type="submit" disabled={savingDispatch} className="px-4 py-1.5 rounded-lg bg-indigo-600 text-white font-semibold cursor-pointer">
                  {savingDispatch ? 'Saving...' : 'Confirm Dispatch'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* MODAL: Request Camp Capacity Expansion */}
      {showShelterRequestModal && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-xs p-4">
          <div className="bg-white rounded-2xl max-w-lg w-full p-6 shadow-xl border border-[#D8DEE8] space-y-4 text-xs">
            <div className="flex items-center justify-between pb-3 border-b border-gray-100">
              <h3 className="text-sm font-bold text-[#172033]">Request Shelter Capacity / New Camp</h3>
              <button type="button" onClick={() => setShowShelterRequestModal(false)} className="p-1 rounded hover:bg-slate-100 cursor-pointer">
                <X className="w-4 h-4" />
              </button>
            </div>
            <form onSubmit={handleCreateShelterRequest} className="space-y-3">
              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block font-semibold text-[#172033] mb-1">Target Camp</label>
                  <select
                    value={shelterRequestData.shelter_id}
                    onChange={(e) => {
                      const id = e.target.value;
                      const match = (campsAndShelters.shelters || []).find((s) => String(s.shelter_id) === String(id));
                      setShelterRequestData({
                        ...shelterRequestData,
                        shelter_id: id,
                        shelter_name: match?.shelter_name || '',
                        area: match?.area || shelterRequestData.area,
                      });
                    }}
                    className="w-full h-9 px-2.5 rounded-lg border border-gray-300 bg-white"
                  >
                    <option value="">-- Choose Camp --</option>
                    {(campsAndShelters.shelters || []).map((s) => (
                      <option key={s.shelter_id} value={s.shelter_id}>{s.shelter_name}</option>
                    ))}
                  </select>
                </div>
                <div>
                  <label className="block font-semibold text-[#172033] mb-1">Additional Spaces *</label>
                  <input
                    type="number"
                    min="10"
                    required
                    value={shelterRequestData.requested_capacity}
                    onChange={(e) => setShelterRequestData({ ...shelterRequestData, requested_capacity: e.target.value })}
                    className="w-full h-9 px-3 rounded-lg border border-gray-300"
                  />
                </div>
              </div>
              <div>
                <label className="block font-semibold text-[#172033] mb-1">Justification *</label>
                <textarea
                  required
                  rows={3}
                  value={shelterRequestData.reason}
                  onChange={(e) => setShelterRequestData({ ...shelterRequestData, reason: e.target.value })}
                  className="w-full p-2.5 rounded-lg border border-gray-300"
                />
              </div>
              <div className="flex justify-end gap-2 pt-2 border-t border-gray-100">
                <button type="button" onClick={() => setShowShelterRequestModal(false)} className="px-3.5 py-1.5 rounded-lg border border-gray-300 font-medium cursor-pointer">
                  Cancel
                </button>
                <button type="submit" disabled={savingShelterRequest} className="px-4 py-1.5 rounded-lg bg-teal-600 text-white font-semibold cursor-pointer">
                  {savingShelterRequest ? 'Submitting...' : 'Submit Request'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* MODAL: Camp Detail */}
      {campDetailState.open && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-xs p-4">
          <div className="bg-white rounded-2xl max-w-2xl w-full p-6 shadow-xl border border-[#D8DEE8] space-y-4 max-h-[90vh] overflow-y-auto text-xs">
            <div className="flex items-center justify-between pb-3 border-b border-gray-100">
              <h3 className="text-base font-bold text-[#172033]">{campDetailState.data?.camp?.shelter_name || 'Camp Details'}</h3>
              <button type="button" onClick={() => setCampDetailState({ open: false, loading: false, error: null, data: null })} className="p-1.5 rounded-lg hover:bg-slate-100 cursor-pointer">
                <X className="w-4 h-4" />
              </button>
            </div>
            {campDetailState.loading ? (
              <p className="text-[#5B6475] py-6 text-center">Loading camp details...</p>
            ) : campDetailState.error ? (
              <p className="text-rose-700 bg-rose-50 border border-rose-200 rounded-xl p-3">{campDetailState.error}</p>
            ) : campDetailState.data && (
              <div className="space-y-4">
                <div className="grid grid-cols-2 sm:grid-cols-3 gap-3 bg-slate-50 p-3.5 rounded-xl border border-slate-100">
                  <div><strong className="block text-[#5B6475]">Area</strong>{campDetailState.data.camp.area}</div>
                  <div><strong className="block text-[#5B6475]">Status</strong>{campDetailState.data.camp.status}</div>
                  <div><strong className="block text-[#5B6475]">Occupancy</strong>{campDetailState.data.camp.current_occupancy} / {campDetailState.data.camp.capacity}</div>
                </div>
                <div>
                  <h4 className="font-bold text-[#172033] mb-1.5">Assigned Camp Admins ({campDetailState.data.camp_admins?.length || 0})</h4>
                  {(campDetailState.data.camp_admins || []).length === 0 ? (
                    <p className="text-[#5B6475]">No camp admins assigned.</p>
                  ) : (
                    <div className="space-y-1">
                      {campDetailState.data.camp_admins.map((ca) => (
                        <div key={ca.id} className="p-2 rounded-lg bg-slate-50 flex justify-between">
                          <span><strong>{ca.name}</strong> ({ca.email})</span>
                          <span className="uppercase text-[10px] font-bold text-blue-700">{ca.role}</span>
                        </div>
                      ))}
                    </div>
                  )}
                </div>
                <div>
                  <h4 className="font-bold text-[#172033] mb-1.5">Available Resources at Camp ({campDetailState.data.inventories?.length || 0})</h4>
                  {(campDetailState.data.inventories || []).length === 0 ? (
                    <p className="text-[#5B6475]">No camp inventory records logged.</p>
                  ) : (
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-2">
                      {campDetailState.data.inventories.map((inv) => (
                        <div key={inv.id} className="p-2 rounded-lg bg-slate-50 flex justify-between">
                          <span>{inv.item_name}</span>
                          <strong>{inv.quantity} {inv.unit || 'units'}</strong>
                        </div>
                      ))}
                    </div>
                  )}
                </div>
              </div>
            )}
          </div>
        </div>
      )}

      {/* MODAL: Volunteer Detail & History */}
      {volunteerDetailState.open && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-xs p-4">
          <div className="bg-white rounded-2xl max-w-2xl w-full p-6 shadow-xl border border-[#D8DEE8] space-y-4 max-h-[90vh] overflow-y-auto text-xs">
            <div className="flex items-center justify-between pb-3 border-b border-gray-100">
              <h3 className="text-base font-bold text-[#172033]">{volunteerDetailState.data?.volunteer?.name || 'Volunteer Profile'}</h3>
              <button type="button" onClick={() => setVolunteerDetailState({ open: false, loading: false, error: null, data: null })} className="p-1.5 rounded-lg hover:bg-slate-100 cursor-pointer">
                <X className="w-4 h-4" />
              </button>
            </div>
            {volunteerDetailState.loading ? (
              <p className="text-[#5B6475] py-6 text-center">Loading volunteer profile...</p>
            ) : volunteerDetailState.error ? (
              <p className="text-rose-700 bg-rose-50 border border-rose-200 rounded-xl p-3">{volunteerDetailState.error}</p>
            ) : volunteerDetailState.data && (
              <div className="space-y-4">
                <div className="grid grid-cols-2 sm:grid-cols-3 gap-3 bg-slate-50 p-3.5 rounded-xl border border-slate-100">
                  <div><strong className="block text-[#5B6475]">Code</strong>{volunteerDetailState.data.volunteer.volunteer_code}</div>
                  <div><strong className="block text-[#5B6475]">Email</strong>{volunteerDetailState.data.volunteer.email || '—'}</div>
                  <div><strong className="block text-[#5B6475]">Phone</strong>{volunteerDetailState.data.volunteer.phone || '—'}</div>
                  <div><strong className="block text-[#5B6475]">Preferred Camp</strong>{volunteerDetailState.data.volunteer.preferred_shelter?.shelter_name || volunteerDetailState.data.volunteer.assigned_area || '—'}</div>
                  <div><strong className="block text-[#5B6475]">Approved Camp</strong>{volunteerDetailState.data.volunteer.shelter?.shelter_name || 'Unassigned'}</div>
                  <div><strong className="block text-[#5B6475]">Status</strong>{volunteerDetailState.data.volunteer.is_available ? 'Available' : volunteerDetailState.data.volunteer.assignment_status}</div>
                  <div className="col-span-2 sm:col-span-3"><strong className="block text-[#5B6475]">Skills</strong>{volunteerDetailState.data.volunteer.skills || 'General relief'}</div>
                </div>
                <div>
                  <h4 className="font-bold text-[#172033] mb-1.5">Assignment History ({volunteerDetailState.data.assignments?.length || 0})</h4>
                  {(volunteerDetailState.data.assignments || []).length === 0 ? (
                    <p className="text-[#5B6475]">No assignments recorded yet.</p>
                  ) : (
                    <div className="space-y-1">
                      {volunteerDetailState.data.assignments.map((a) => (
                        <div key={a.id} className="p-2 rounded-lg bg-slate-50 flex justify-between gap-2">
                          <span><strong>{a.emergency_request?.request_number || a.shelter?.shelter_name || a.assignment_type}</strong>{a.notes ? ` — ${a.notes}` : ''}</span>
                          <StatusBadge status={a.status} />
                        </div>
                      ))}
                    </div>
                  )}
                </div>
                <div>
                  <h4 className="font-bold text-[#172033] mb-1.5">Camp Duty &amp; Attendance History ({volunteerDetailState.data.attendances?.length || 0})</h4>
                  {(volunteerDetailState.data.attendances || []).length === 0 ? (
                    <p className="text-[#5B6475]">No attendance check-ins logged.</p>
                  ) : (
                    <div className="space-y-1">
                      {volunteerDetailState.data.attendances.map((att) => (
                        <div key={att.id} className="p-2 rounded-lg bg-slate-50 flex justify-between gap-2">
                          <span>{att.camp_name || `Camp #${att.shelter_id}`} · {att.check_in_at ? new Date(att.check_in_at).toLocaleString() : '—'}</span>
                          <span className="font-semibold text-[#172033]">{att.status}</span>
                        </div>
                      ))}
                    </div>
                  )}
                </div>
              </div>
            )}
          </div>
        </div>
      )}
    </div>
  );
}

export default OrganizationDashboardView;
