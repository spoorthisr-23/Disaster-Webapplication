import React, { useState, useEffect } from 'react';
import { Sidebar } from './components/Sidebar';
import { TopHeader } from './components/TopHeader';
import { DashboardView } from './components/DashboardView';
import { DisasterEventsView } from './components/DisasterEventsView';
import { EmergencyRequestsView } from './components/EmergencyRequestsView';
import { IncidentReportsView } from './components/IncidentReportsView';
import { ResourcesView } from './components/ResourcesView';
import { DistributionsView } from './components/DistributionsView';
import { SheltersView } from './components/SheltersView';
import { VolunteersView } from './components/VolunteersView';
import { OrganizationDashboardView } from './components/OrganizationDashboardView';
import { CitizenPortalView } from './components/CitizenPortalView';
import { LoginView } from './components/LoginView';
import { CampDashboardView } from './components/CampDashboardView';
import { CampInventoryView } from './components/CampInventoryView';
import { CampDailyReportView } from './components/CampDailyReportView';
import { VolunteerTasksView } from './components/VolunteerTasksView';
import { LogisticsView } from './components/LogisticsView';

const routeTabs = {
  '/camp/dashboard': 'campDashboard',
  '/camp/inventory': 'campInventory',
  '/camp/daily-report': 'campReports',
  '/volunteer/tasks': 'volunteerTasks',
  '/logistics/requests': 'supplyRequests',
  '/logistics/transfers': 'supplyTransfers',
};

const tabRoutes = Object.fromEntries(Object.entries(routeTabs).map(([route, tab]) => [tab, route]));
const protectedTabs = new Set(Object.values(routeTabs));

function defaultTabForUser(user) {
  if (user?.role === 'camp_head') return 'campDashboard';
  if (user?.role === 'volunteer') return 'volunteerTasks';
  if (user?.role === 'organization') return 'organization';
  return 'dashboard';
}

function tabForPath(pathname, user) {
  return routeTabs[pathname] || defaultTabForUser(user);
}

export function App() {
  const [user, setUser] = useState(() => {
    try {
      const stored = localStorage.getItem('auth_user');
      return stored ? JSON.parse(stored) : null;
    } catch {
      return null;
    }
  });

  const [activeTab, setActiveTab] = useState(() => {
    if (routeTabs[window.location.pathname]) return routeTabs[window.location.pathname];
    try {
      const stored = localStorage.getItem('auth_user');
      const u = stored ? JSON.parse(stored) : null;
      return defaultTabForUser(u);
    } catch {
      return 'dashboard';
    }
  });

  const [orgActiveSection, setOrgActiveSection] = useState('overview');
  const [isMobileSidebarOpen, setIsMobileSidebarOpen] = useState(false);

  const [isAuthView, setIsAuthView] = useState(() => {
    return window.location.pathname === '/login';
  });

  // Listen to popstate for back/forward browser button navigation
  useEffect(() => {
    const handlePopState = () => {
      const path = window.location.pathname;
      setIsAuthView(path === '/login');
      setActiveTab(tabForPath(path, user));
    };
    window.addEventListener('popstate', handlePopState);
    return () => window.removeEventListener('popstate', handlePopState);
  }, [user]);

  const navigateToTab = (tab) => {
    setIsAuthView(false);
    setActiveTab(tab);
    const path = tabRoutes[tab] || '/';
    if (window.location.pathname !== path) {
      window.history.pushState({}, '', path);
    }
  };

  const handleOpenLogin = () => {
    setIsAuthView(true);
    window.history.pushState({}, '', '/login');
  };

  const handleCloseLogin = () => {
    setIsAuthView(false);
    const tab = defaultTabForUser(user);
    setActiveTab(tab);
    window.history.pushState({}, '', tabRoutes[tab] || '/');
  };

  const handleLoginSuccess = (loggedInUser) => {
    setUser(loggedInUser);
    setIsAuthView(false);
    const tab = defaultTabForUser(loggedInUser);
    setActiveTab(tab);
    window.history.pushState({}, '', tabRoutes[tab] || '/');
  };

  const handleLogout = async () => {
    try {
      const token = localStorage.getItem('auth_token');
      if (token) {
        await fetch('/api/logout', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'Authorization': `Bearer ${token}`,
          },
        }).catch(() => {});
      }
    } finally {
      localStorage.removeItem('auth_token');
      localStorage.removeItem('auth_user');
      setUser(null);
      setIsAuthView(true);
      setActiveTab('dashboard');
      window.history.pushState({}, '', '/login');
    }
  };

  useEffect(() => {
    if (protectedTabs.has(activeTab) && !user) {
      setIsAuthView(true);
      if (window.location.pathname !== '/login') {
        window.history.replaceState({}, '', '/login');
      }
      return;
    }

    if (!user) return;
    const allowedRoles = {
      campDashboard: ['camp_head'],
      campInventory: ['camp_head'],
      campReports: ['camp_head'],
      volunteerTasks: ['volunteer'],
      supplyRequests: ['admin', 'camp_head'],
      supplyTransfers: ['admin', 'camp_head'],
    };
    if (allowedRoles[activeTab] && !allowedRoles[activeTab].includes(user.role)) {
      navigateToTab(defaultTabForUser(user));
    }
  }, [activeTab, user]);

  // Standalone, clean full-screen Login page without navbar/tabs
  if (isAuthView && !user) {
    return <LoginView onLoginSuccess={handleLoginSuccess} onCancel={handleCloseLogin} />;
  }
  if (protectedTabs.has(activeTab) && !user) {
    return <LoginView onLoginSuccess={handleLoginSuccess} onCancel={handleCloseLogin} />;
  }

  return (
    <div className="min-h-screen bg-[#F7F9FC] text-[#172033] flex font-sans antialiased">
      {/* 1. Left Sidebar Navigation (Clean permanent left sidebar) */}
      <Sidebar
        activeTab={activeTab}
        setActiveTab={navigateToTab}
        user={user}
        onLogout={handleLogout}
        onOpenLogin={handleOpenLogin}
        isMobileOpen={isMobileSidebarOpen}
        setIsMobileOpen={setIsMobileSidebarOpen}
        orgActiveSection={orgActiveSection}
        setOrgActiveSection={setOrgActiveSection}
      />

      {/* 2. Main Content Viewport */}
      <div className="flex-1 flex flex-col min-w-0 min-h-screen">
        <TopHeader
          activeTab={activeTab}
          user={user}
          onLogout={handleLogout}
          onOpenLogin={handleOpenLogin}
          onOpenMobileSidebar={() => setIsMobileSidebarOpen(true)}
        />

        <main className="flex-1 w-full max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6">
          {activeTab === 'dashboard' && <DashboardView onNavigate={setActiveTab} />}
          {activeTab === 'citizen' && <CitizenPortalView onNavigate={setActiveTab} />}
          {activeTab === 'organization' && (
            <OrganizationDashboardView
              onNavigate={setActiveTab}
              activeSection={orgActiveSection}
              setActiveSection={setOrgActiveSection}
            />
          )}
          {activeTab === 'events' && <DisasterEventsView />}
          {activeTab === 'requests' && <EmergencyRequestsView />}
          {activeTab === 'incidents' && <IncidentReportsView />}
          {activeTab === 'resources' && <ResourcesView />}
          {activeTab === 'distributions' && <DistributionsView />}
          {activeTab === 'shelters' && <SheltersView />}
          {activeTab === 'volunteers' && <VolunteersView />}
          {activeTab === 'campDashboard' && <CampDashboardView onNavigate={navigateToTab} />}
          {activeTab === 'campInventory' && <CampInventoryView />}
          {activeTab === 'campReports' && <CampDailyReportView />}
          {activeTab === 'volunteerTasks' && <VolunteerTasksView />}
          {activeTab === 'supplyRequests' && <LogisticsView mode="requests" user={user} />}
          {activeTab === 'supplyTransfers' && <LogisticsView mode="transfers" user={user} />}
        </main>

        <footer className="bg-white border-t border-[#D8DEE8] py-4 mt-auto text-xs text-[#5B6475] text-center">
          <div className="max-w-7xl mx-auto px-4">
            <p className="font-semibold text-[#172033]">
              Disaster Relief and Emergency Management System
            </p>
            <p className="mt-0.5 text-[11px]">
              Connected to Live MySQL Database (<code>disaster_relief_db</code>) &amp; Edge API Backend
            </p>
          </div>
        </footer>
      </div>
    </div>
  );
}

export default App;
