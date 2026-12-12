import React from 'react';
import { AdminOverviewSection } from './AdminOverviewSection';
import { AdminOrganizationsSection } from './AdminOrganizationsSection';
import { AdminCampsSection } from './AdminCampsSection';
import { AdminUsersSection } from './AdminUsersSection';
import { AdminVolunteersSection } from './AdminVolunteersSection';
import { AdminPlatformMonitoringSection } from './AdminPlatformMonitoringSection';
import { AdminReportsSection } from './AdminReportsSection';
import { AdminActivityLogsSection } from './AdminActivityLogsSection';
import { SimulationMapPanel } from '../shared/SimulationMapPanel';

export function AdminDashboardView({ activeSection = 'overview', setActiveSection, user }) {
  return (
    <div className="space-y-6">
      {activeSection === 'overview' && <AdminOverviewSection onSelectSection={setActiveSection} />}
      {activeSection === 'organizations' && <AdminOrganizationsSection />}
      {activeSection === 'camps' && <AdminCampsSection />}
      {activeSection === 'users' && <AdminUsersSection currentUser={user} />}
      {activeSection === 'volunteers' && <AdminVolunteersSection />}
      {activeSection === 'monitoring' && <AdminPlatformMonitoringSection />}
      {activeSection === 'reports' && <AdminReportsSection />}
      {activeSection === 'logs' && <AdminActivityLogsSection />}
      {activeSection === 'simulation' && <SimulationMapPanel role="admin" />}
    </div>
  );
}

export default AdminDashboardView;
