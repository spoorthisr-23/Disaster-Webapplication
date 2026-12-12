import React from 'react';
import { AdminOverviewSection } from './AdminOverviewSection';
import { AdminOrganizationsSection } from './AdminOrganizationsSection';
import { AdminUsersSection } from './AdminUsersSection';
import { AdminDisastersSection } from './AdminDisastersSection';
import { AdminSosSection } from './AdminSosSection';
import { AdminRescueSection } from './AdminRescueSection';
import { AdminCampsSection } from './AdminCampsSection';
import { AdminResourcesSection } from './AdminResourcesSection';
import { AdminReportsSection } from './AdminReportsSection';
import { AdminActivityLogsSection } from './AdminActivityLogsSection';
import { SimulationMapPanel } from '../shared/SimulationMapPanel';

export function AdminDashboardView({ activeSection = 'overview', setActiveSection, user }) {
  return (
    <div className="space-y-6">
      {activeSection === 'overview' && <AdminOverviewSection onSelectSection={setActiveSection} />}
      {activeSection === 'organizations' && <AdminOrganizationsSection />}
      {activeSection === 'users' && <AdminUsersSection currentUser={user} />}
      {activeSection === 'disasters' && <AdminDisastersSection />}
      {activeSection === 'sos' && <AdminSosSection />}
      {activeSection === 'rescue' && <AdminRescueSection />}
      {activeSection === 'camps' && <AdminCampsSection />}
      {activeSection === 'simulation' && <SimulationMapPanel role="admin" />}
      {activeSection === 'resources' && <AdminResourcesSection />}
      {activeSection === 'reports' && <AdminReportsSection />}
      {activeSection === 'logs' && <AdminActivityLogsSection />}
    </div>
  );
}

export default AdminDashboardView;
