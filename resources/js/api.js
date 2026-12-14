// Central API service connecting to Laravel Backend (supports VITE_API_URL or relative proxy)
const API_BASE = import.meta.env.VITE_API_URL || '/api';

async function request(endpoint, options = {}) {
  const url = `${API_BASE}${endpoint}`;
  const token = typeof window !== 'undefined' ? localStorage.getItem('auth_token') : null;
  const authHeaders = token ? { 'Authorization': `Bearer ${token}` } : {};

  const config = {
    headers: {
      'Content-Type': 'application/json',
      'Accept': 'application/json',
      ...authHeaders,
      ...options.headers,
    },
    ...options,
  };

  try {
    const res = await fetch(url, config);
    const data = await res.json().catch(() => null);
    if (!res.ok) {
      const errorMsg = data?.message || `Request failed with status ${res.status}`;
      const error = new Error(errorMsg);
      error.status = res.status;
      if (
        res.status === 401 &&
        token &&
        typeof window !== 'undefined' &&
        !endpoint.startsWith('/login') &&
        !endpoint.startsWith('/logout')
      ) {
        localStorage.removeItem('auth_token');
        localStorage.removeItem('auth_user');
        window.dispatchEvent(new CustomEvent('auth:unauthorized'));
      }
      throw error;
    }
    return data;
  } catch (err) {
    console.error(`API Error on [${options.method || 'GET'} ${endpoint}]:`, err);
    throw err;
  }
}

export const api = {
  // 1. Disaster Events
  getDisasterEvents: () => request('/disaster-events'),
  getDisasterEvent: (id) => request(`/disaster-events/${id}`),
  createDisasterEvent: (data) => request('/disaster-events', { method: 'POST', body: JSON.stringify(data) }),
  updateDisasterEvent: (id, data) => request(`/disaster-events/${id}`, { method: 'PUT', body: JSON.stringify(data) }),
  deleteDisasterEvent: (id) => request(`/disaster-events/${id}`, { method: 'DELETE' }),

  // 2. Emergency Requests
  getEmergencyRequests: () => request('/emergency-requests'),
  getEmergencyRequest: (id) => request(`/emergency-requests/${id}`),
  createEmergencyRequest: (data) => request('/emergency-requests', { method: 'POST', body: JSON.stringify(data) }),
  updateEmergencyRequest: (id, data) => request(`/emergency-requests/${id}`, { method: 'PUT', body: JSON.stringify(data) }),

  // 3. Incident Reports
  getIncidentReports: () => request('/incident-reports'),
  getIncidentReport: (id) => request(`/incident-reports/${id}`),
  createIncidentReport: (data) => request('/incident-reports', { method: 'POST', body: JSON.stringify(data) }),

  // 4. Warehouse Resources
  getResources: () => request('/resources'),
  getResource: (id) => request(`/resources/${id}`),
  createResource: (data) => request('/resources', { method: 'POST', body: JSON.stringify(data) }),
  updateResource: (id, data) => request(`/resources/${id}`, { method: 'PUT', body: JSON.stringify(data) }),

  // 5. Aid Distributions
  getDistributions: () => request('/distributions'),
  getDistribution: (id) => request(`/distributions/${id}`),
  createDistribution: (data) => request('/distributions', { method: 'POST', body: JSON.stringify(data) }),

  // 6. Shelters (Real DB Table)
  getShelters: () => request('/shelters'),
  getShelter: (id) => request(`/shelters/${id}`),
  createShelter: (data) => request('/shelters', { method: 'POST', body: JSON.stringify(data) }),
  updateShelter: (id, data) => request(`/shelters/${id}`, { method: 'PUT', body: JSON.stringify(data) }),

  // 7. Volunteers (Real DB Table)
  getVolunteers: () => request('/volunteers'),
  getVolunteer: (id) => request(`/volunteers/${id}`),
  createVolunteer: (data) => request('/volunteers', { method: 'POST', body: JSON.stringify(data) }),
  updateVolunteer: (id, data) => request(`/volunteers/${id}`, { method: 'PUT', body: JSON.stringify(data) }),

  // 8. Relief Requests (Real DB Table matching distributions)
  getReliefRequests: () => request('/relief-requests'),
  getReliefRequest: (id) => request(`/relief-requests/${id}`),
  createReliefRequest: (data) => request('/relief-requests', { method: 'POST', body: JSON.stringify(data) }),
  updateReliefRequest: (id, data) => request(`/relief-requests/${id}`, { method: 'PUT', body: JSON.stringify(data) }),

  // 9. Organization Dashboard & Scoped Operations
  getOrganizations: () => request('/organizations'),
  getOrganizationDashboard: (orgId) => request(orgId ? `/organization/dashboard?organization_id=${orgId}` : '/organization/dashboard'),
  getOrganizationCampDetail: (campId, orgId) =>
    request(orgId ? `/organization/camps/${campId}?organization_id=${orgId}` : `/organization/camps/${campId}`),
  getOrganizationVolunteerDetail: (volId, orgId) =>
    request(orgId ? `/organization/volunteers/${volId}?organization_id=${orgId}` : `/organization/volunteers/${volId}`),
  assignVolunteer: (id, data) => request(`/organization/volunteers/${id}/assign`, { method: 'POST', body: JSON.stringify(data) }),
  updateOrgResource: (id, data) => request(`/organization/resources/${id}`, { method: 'PUT', body: JSON.stringify(data) }),
  createOrgResource: (data) => request('/organization/resources', { method: 'POST', body: JSON.stringify(data) }),
  updateCampOccupancy: (id, data) => request(`/organization/shelters/${id}/occupancy`, { method: 'PUT', body: JSON.stringify(data) }),
  requestShelterCapacity: (data) => request('/organization/shelter-requests', { method: 'POST', body: JSON.stringify(data) }),
  createDispatch: (data) => request('/organization/distributions', { method: 'POST', body: JSON.stringify(data) }),
  getOrganizationSupplyRequests: (params = '') => request(`/organization/supply-requests${params}`),
  getOrganizationSupplyRequest: (id) => request(`/organization/supply-requests/${id}`),
  approveOrganizationSupplyRequest: (id, data = {}) =>
    request(`/organization/supply-requests/${id}/approve`, { method: 'POST', body: JSON.stringify(data) }),
  rejectOrganizationSupplyRequest: (id, rejection_reason) =>
    request(`/organization/supply-requests/${id}/reject`, { method: 'POST', body: JSON.stringify({ rejection_reason }) }),
  fulfillOrganizationSupplyRequest: (id) =>
    request(`/organization/supply-requests/${id}/fulfill`, { method: 'POST' }),
  getOrganizationCamps: () => request('/organization/camps'),
  getOrganizationSosRequests: () => request('/organization/sos-requests'),
  updateOrganizationSosStatus: (sosId, data) =>
    request(`/organization/sos-requests/${sosId}/status`, { method: 'PATCH', body: JSON.stringify(data) }),
  getOrganizationNearbyVolunteers: (sosId, params = '') =>
    request(`/organization/sos-requests/${sosId}/nearby-volunteers${params}`),
  assignOrganizationSosVolunteer: (sosId, data) =>
    request(`/organization/sos-requests/${sosId}/assign-volunteer`, { method: 'POST', body: JSON.stringify(data) }),
  getOrganizationSimulation: () => request('/organization/simulation/bengaluru'),
  createOrganizationCamp: (data) => request('/organization/camps', { method: 'POST', body: JSON.stringify(data) }),
  updateOrganizationCamp: (id, data) => request(`/organization/camps/${id}`, { method: 'PUT', body: JSON.stringify(data) }),
  getOrganizationCampAdmins: () => request('/organization/camp-admins'),
  createOrganizationCampAdmin: (data) =>
    request('/organization/camp-admins', { method: 'POST', body: JSON.stringify(data) }),
  assignOrganizationCampAdminCamp: (id, shelter_id) =>
    request(`/organization/camp-admins/${id}/camp`, { method: 'PATCH', body: JSON.stringify({ shelter_id }) }),
  updateOrganizationCampAdminStatus: (id, is_active) =>
    request(`/organization/camp-admins/${id}/status`, { method: 'PATCH', body: JSON.stringify({ is_active }) }),
  createOrganizationVolunteer: (data) =>
    request('/organization/volunteers', { method: 'POST', body: JSON.stringify(data) }),
  assignOrganizationVolunteerCamp: (id, payload) =>
    request(`/organization/volunteers/${id}/camp`, { method: 'PATCH', body: JSON.stringify(payload) }),
  getOrganizationReports: () => request('/organization/reports'),
  getOrganizationProfile: () => request('/organization/profile'),
  updateOrganizationProfile: (data) =>
    request('/organization/profile', { method: 'PUT', body: JSON.stringify(data) }),

  // 10. Auth Operations
  logout: () => request('/logout', { method: 'POST' }),
  getMe: () => request('/me'),

  // 11. Admin Command Center Operations
  adminOverview: () => request('/admin/overview'),
  adminOrganizations: (params = '') => request(`/admin/organizations${params}`),
  adminCreateOrganization: (payload) =>
    request('/admin/organizations', { method: 'POST', body: JSON.stringify(payload) }),
  adminOrganizationDetail: (id) => request(`/admin/organizations/${id}`),
  adminUpdateOrganizationStatus: (id, status) =>
    request(`/admin/organizations/${id}/status`, { method: 'PATCH', body: JSON.stringify({ status }) }),
  adminUsers: (params = '') => request(`/admin/users${params}`),
  adminCreateUser: (payload) =>
    request('/admin/users', { method: 'POST', body: JSON.stringify(payload) }),
  adminUpdateUserStatus: (id, is_active) =>
    request(`/admin/users/${id}/status`, { method: 'PATCH', body: JSON.stringify({ is_active }) }),
  adminUpdateUserRole: (id, payload) =>
    request(`/admin/users/${id}/role`, { method: 'PATCH', body: JSON.stringify(payload) }),
  adminDisasters: (params = '') => request(`/admin/disasters${params}`),
  adminCreateDisaster: (data) =>
    request('/admin/disasters', { method: 'POST', body: JSON.stringify(data) }),
  adminUpdateDisaster: (id, data) =>
    request(`/admin/disasters/${id}`, { method: 'PUT', body: JSON.stringify(data) }),
  adminSosRequests: (params = '') => request(`/admin/sos-requests${params}`),
  adminSosDetail: (id) => request(`/admin/sos-requests/${id}`),
  adminUpdateSosRequest: (id, data) =>
    request(`/admin/sos-requests/${id}`, { method: 'PATCH', body: JSON.stringify(data) }),
  adminRescueCoordination: () => request('/admin/rescue-coordination'),
  adminNearbyVolunteers: (sosId, params = '') =>
    request(`/admin/sos-requests/${sosId}/nearby-volunteers${params}`),
  adminAssignRescueVolunteer: (data) =>
    request('/admin/rescue-coordination/assign', { method: 'POST', body: JSON.stringify(data) }),
  adminCamps: (params = '') => request(`/admin/camps${params}`),
  adminCreateCamp: (data) =>
    request('/admin/camps', { method: 'POST', body: JSON.stringify(data) }),
  adminUpdateCamp: (id, data) =>
    request(`/admin/camps/${id}`, { method: 'PUT', body: JSON.stringify(data) }),
  adminAssignCampOrganization: (shelterId, organization_id) =>
    request(`/admin/camps/${shelterId}/organization`, { method: 'PATCH', body: JSON.stringify({ organization_id }) }),
  adminVolunteers: (params = '') => request(`/admin/volunteers${params}`),
  adminResources: (params = '') => request(`/admin/resources${params}`),
  adminReports: () => request('/admin/reports'),
  adminActivityLogs: (params = '') => request(`/admin/activity-logs${params}`),
  adminBengaluruSimulation: () => request('/admin/simulation/bengaluru'),

  // 12. Camp Admin Portal Operations (Scoped to Assigned Camp)
  campAdminOverview: () => request('/camp-admin/overview'),
  campAdminInfo: () => request('/camp-admin/camp'),
  campAdminUpdateInfo: (data) => request('/camp-admin/camp', { method: 'PUT', body: JSON.stringify(data) }),
  campAdminOccupancy: () => request('/camp-admin/occupancy'),
  campAdminUpdateOccupancy: (current_occupancy) =>
    request('/camp-admin/occupancy', { method: 'PUT', body: JSON.stringify({ current_occupancy }) }),
  campAdminRequestCapacity: (data) =>
    request('/camp-admin/occupancy/request-capacity', { method: 'POST', body: JSON.stringify(data) }),
  campAdminVolunteers: () => request('/camp-admin/volunteers'),
  campAdminVolunteerDetail: (volunteerId) => request(`/camp-admin/volunteers/${volunteerId}`),
  campAdminAssignments: () => request('/camp-admin/assignments'),
  campAdminAssignTask: (volunteerId, data) =>
    request(`/camp-admin/volunteers/${volunteerId}/tasks`, { method: 'POST', body: JSON.stringify(data) }),
  campAdminVerifyIdentity: (data) =>
    request('/camp-admin/verify', { method: 'POST', body: JSON.stringify(data) }),
  campAdminAttendance: () => request('/camp-admin/attendance'),
  campAdminCheckIn: (data) =>
    request('/camp-admin/attendance/check-in', { method: 'POST', body: JSON.stringify(data) }),
  campAdminStartDuty: (id) =>
    request(`/camp-admin/attendance/${id}/start-duty`, { method: 'POST' }),
  campAdminCheckOut: (id) =>
    request(`/camp-admin/attendance/${id}/check-out`, { method: 'POST' }),
  campAdminResources: () => request('/camp-admin/resources'),
  campAdminSupplyRequests: () => request('/camp-admin/supply-requests'),
  campAdminStoreSupplyRequest: (data) =>
    request('/camp-admin/supply-requests', { method: 'POST', body: JSON.stringify(data) }),
  campAdminSosRequests: (params = '') => request(`/camp-admin/sos-requests${params}`),
  campAdminNearbyVolunteers: (sosId, params = '') =>
    request(`/camp-admin/sos-requests/${sosId}/nearby-volunteers${params}`),
  campAdminAssignVolunteer: (sosId, data) =>
    request(`/camp-admin/sos-requests/${sosId}/assign-volunteer`, { method: 'POST', body: JSON.stringify(data) }),
  campAdminUpdateSosStatus: (id, data) =>
    request(`/camp-admin/sos-requests/${id}/status`, { method: 'PATCH', body: JSON.stringify(data) }),
  campAdminNotifications: (params = '') => request(`/camp-admin/notifications${params}`),
  campAdminMarkNotificationRead: (notificationId) =>
    request(`/camp-admin/notifications/${notificationId}/read`, { method: 'POST' }),
  campAdminMarkAllNotificationsRead: () =>
    request('/camp-admin/notifications/read-all', { method: 'POST' }),
  campAdminMap: () => request('/camp-admin/map'),
  campAdminRecommendSos: (data) =>
    request('/camp-admin/recommendations', { method: 'POST', body: JSON.stringify(data) }),
  campAdminActivities: () => request('/camp-admin/activities'),
  campAdminBengaluruSimulation: () => request('/camp-admin/simulation/bengaluru'),
};
