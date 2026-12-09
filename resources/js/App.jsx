import React, { useState, useEffect } from 'react';
import { api } from './api';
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
import { AdminDashboardView } from './components/admin/AdminDashboardView';
import { CampAdminDashboardView } from './components/camp/CampAdminDashboardView';
import { VolunteerDashboardView } from './components/volunteer/VolunteerDashboardView';
import { CitizenPortalView } from './components/CitizenPortalView';
import { LoginView } from './components/LoginView';

function resolveDefaultTabForUser(u) {
  if (u?.role === 'admin') return 'admin';
  if (u?.role === 'camp_head' || u?.role === 'camp_admin') return 'camp_admin';
  if (u?.role === 'organization') return 'organization';
  if (u?.role === 'volunteer') return 'volunteer';
  return 'dashboard';
}

function resolveDefaultPathForUser(u) {
  if (u?.role === 'admin') return '/admin';
  if (u?.role === 'camp_head' || u?.role === 'camp_admin') return '/camp-admin';
  if (u?.role === 'organization') return '/organization';
  if (u?.role === 'volunteer') return '/volunteer';
  return '/';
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
    try {
      const stored = localStorage.getItem('auth_user');
      const u = stored ? JSON.parse(stored) : null;
      return resolveDefaultTabForUser(u);
    } catch {
      return 'dashboard';
    }
  });

  const [orgActiveSection, setOrgActiveSection] = useState('overview');
  const [adminSection, setAdminSection] = useState('overview');
  const [campSection, setCampSection] = useState('overview');
  const [campUnreadCount, setCampUnreadCount] = useState(0);
  const [volunteerSection, setVolunteerSection] = useState('overview');
  const [volunteerUnreadCount, setVolunteerUnreadCount] = useState(0);
  const [isMobileSidebarOpen, setIsMobileSidebarOpen] = useState(false);

  const [isAuthView, setIsAuthView] = useState(() => {
    return window.location.pathname === '/login';
  });

  // Keep stored user profile synced on page reload without colliding with fresh login
  useEffect(() => {
    const token = localStorage.getItem('auth_token');
    if (!token) return;
    let cancelled = false;
    const timer = setTimeout(() => {
      api
        .getMe()
        .then((res) => {
          if (cancelled || !res?.user) return;
          localStorage.setItem('auth_user', JSON.stringify(res.user));
          setUser(res.user);
          setActiveTab((prev) =>
            ['dashboard', 'camp_admin', 'admin', 'organization', 'volunteer'].includes(prev)
              ? resolveDefaultTabForUser(res.user)
              : prev
          );
        })
        .catch(() => {});
    }, 1500);
    return () => {
      cancelled = true;
      clearTimeout(timer);
    };
  }, []);

  // Listen to popstate for back/forward browser button navigation
  useEffect(() => {
    const handlePopState = () => {
      setIsAuthView(window.location.pathname === '/login');
    };
    window.addEventListener('popstate', handlePopState);
    return () => window.removeEventListener('popstate', handlePopState);
  }, []);

  const handleOpenLogin = () => {
    setIsAuthView(true);
    window.history.pushState({}, '', '/login');
  };

  const handleCloseLogin = () => {
    setIsAuthView(false);
    window.history.pushState({}, '', '/');
  };

  const handleLoginSuccess = (loggedInUser, redirectTo) => {
    setUser(loggedInUser);
    setIsAuthView(false);
    const targetPath = redirectTo || resolveDefaultPathForUser(loggedInUser);
    window.history.pushState({}, '', targetPath);
    if (loggedInUser?.role === 'admin') {
      setAdminSection('overview');
    } else if (loggedInUser?.role === 'camp_head' || loggedInUser?.role === 'camp_admin') {
      setCampSection('overview');
    } else if (loggedInUser?.role === 'volunteer') {
      setVolunteerSection('overview');
    } else if (loggedInUser?.role === 'organization') {
      setOrgActiveSection('overview');
    }
    setActiveTab(resolveDefaultTabForUser(loggedInUser));
  };

  const handleLogout = () => {
    const token = localStorage.getItem('auth_token');
    localStorage.removeItem('auth_token');
    localStorage.removeItem('auth_user');
    setCampUnreadCount(0);
    setVolunteerUnreadCount(0);
    setUser(null);
    setIsAuthView(true);
    window.history.pushState({}, '', '/login');

    if (token) {
      void fetch('/api/logout', {
        method: 'POST',
        keepalive: true,
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          Authorization: `Bearer ${token}`,
        },
      }).catch(() => {});
    }
  };

  // Standalone, clean full-screen Login page without navbar/tabs
  if (isAuthView && !user) {
    return <LoginView onLoginSuccess={handleLoginSuccess} onCancel={handleCloseLogin} />;
  }

  return (
    <div className="min-h-screen bg-[#F7F9FC] text-[#172033] flex font-sans antialiased">
      {/* 1. Left Sidebar Navigation (Clean permanent left sidebar) */}
      <Sidebar
        activeTab={activeTab}
        setActiveTab={(tab) => {
          setIsAuthView(false);
          setActiveTab(tab);
          if (window.location.pathname === '/login') {
            window.history.pushState({}, '', '/');
          }
        }}
        user={user}
        onLogout={handleLogout}
        onOpenLogin={handleOpenLogin}
        isMobileOpen={isMobileSidebarOpen}
        setIsMobileOpen={setIsMobileSidebarOpen}
        orgActiveSection={orgActiveSection}
        setOrgActiveSection={setOrgActiveSection}
        adminSection={adminSection}
        setAdminSection={setAdminSection}
        campSection={campSection}
        setCampSection={setCampSection}
        campUnreadCount={campUnreadCount}
        volunteerSection={volunteerSection}
        setVolunteerSection={setVolunteerSection}
        volunteerUnreadCount={volunteerUnreadCount}
      />

      {/* 2. Main Content Viewport */}
      <div className="flex-1 flex flex-col min-w-0 min-h-screen">
        <TopHeader
          activeTab={activeTab}
          user={user}
          onLogout={handleLogout}
          onOpenLogin={handleOpenLogin}
          onOpenMobileSidebar={() => setIsMobileSidebarOpen(true)}
          adminSection={adminSection}
          campSection={campSection}
          volunteerSection={volunteerSection}
        />

        <main className="flex-1 w-full max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6">
          {activeTab === 'admin' && user?.role === 'admin' && (
            <AdminDashboardView
              activeSection={adminSection}
              setActiveSection={setAdminSection}
              user={user}
            />
          )}
          {activeTab === 'camp_admin' && (user?.role === 'camp_head' || user?.role === 'camp_admin') && (
            <CampAdminDashboardView
              activeSection={campSection}
              setActiveSection={setCampSection}
              onUnreadCountChange={setCampUnreadCount}
            />
          )}
          {activeTab === 'volunteer' && user?.role === 'volunteer' && (
            <VolunteerDashboardView
              activeSection={volunteerSection}
              setActiveSection={setVolunteerSection}
              onUnreadCountChange={setVolunteerUnreadCount}
            />
          )}
          {activeTab === 'organization' && user?.role === 'organization' && (
            <OrganizationDashboardView
              onNavigate={setActiveTab}
              activeSection={orgActiveSection}
              setActiveSection={setOrgActiveSection}
            />
          )}
          {activeTab === 'dashboard' && <DashboardView onNavigate={setActiveTab} />}
          {activeTab === 'citizen' && <CitizenPortalView onNavigate={setActiveTab} />}
          {activeTab === 'events' && <DisasterEventsView />}
          {activeTab === 'requests' && <EmergencyRequestsView />}
          {activeTab === 'incidents' && <IncidentReportsView />}
          {activeTab === 'resources' && <ResourcesView />}
          {activeTab === 'distributions' && <DistributionsView />}
          {activeTab === 'shelters' && <SheltersView />}
          {activeTab === 'volunteers' && <VolunteersView />}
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
