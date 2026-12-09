import React, { useState } from 'react';
import {
  LayoutDashboard,
  Building2,
  Package,
  Share2,
  Home,
  HeartHandshake,
  ShieldAlert,
  AlertOctagon,
  AlertTriangle,
  FileText,
  LogOut,
  LogIn,
  ShieldCheck,
  X,
  ChevronDown,
  Activity,
  MapPin,
  Users,
  BarChart3,
  LifeBuoy,
  KeyRound,
  ClipboardList,
  Eye,
} from 'lucide-react';

export function Sidebar({
  activeTab,
  setActiveTab,
  user,
  onLogout,
  onOpenLogin,
  isMobileOpen,
  setIsMobileOpen,
  orgActiveSection = 'overview',
  setOrgActiveSection,
  adminSection = 'overview',
  setAdminSection,
  campSection = 'overview',
  setCampSection,
  campUnreadCount = 0,
  volunteerSection = 'overview',
  setVolunteerSection,
  volunteerUnreadCount = 0,
}) {
  const isAdmin = user?.role === 'admin';
  const isOrg = user?.role === 'organization';
  const isCampAdmin = user?.role === 'camp_head' || user?.role === 'camp_admin';
  const isVolunteer = user?.role === 'volunteer';

  const volunteerNavItems = [
    { id: 'overview', label: 'Volunteer Overview', icon: LayoutDashboard },
    { id: 'assignments', label: 'My Assignments & SOS', icon: HeartHandshake },
    { id: 'notifications', label: 'Duty Notifications', icon: AlertOctagon, badge: volunteerUnreadCount > 0 ? String(volunteerUnreadCount) : null },
    { id: 'attendance', label: 'Camp PIN & Attendance', icon: KeyRound },
    { id: 'reports', label: 'Field Reports', icon: FileText },
  ];

  const campNavItems = [
    { id: 'overview', label: 'Camp Overview', icon: LayoutDashboard },
    { id: 'info', label: 'Camp Information', icon: Home },
    { id: 'map', label: 'Map & Request Coordination', icon: MapPin },
    { id: 'occupancy', label: 'Occupancy Monitoring', icon: Users },
    { id: 'volunteers', label: 'Volunteer Coordination', icon: HeartHandshake },
    { id: 'attendance', label: 'PIN Verification & Attendance', icon: KeyRound },
    { id: 'resources', label: 'Camp Resources', icon: Package },
    { id: 'requests', label: 'Resource Requests', icon: ClipboardList },
    { id: 'sos', label: 'SOS Monitoring', icon: Eye },
    { id: 'activities', label: 'Recent Activities', icon: Activity },
  ];

  const adminNavItems = [
    { id: 'overview', label: 'Dashboard Overview', icon: LayoutDashboard },
    { id: 'organizations', label: 'Organization Management', icon: Building2 },
    { id: 'users', label: 'User Management', icon: Users },
    { id: 'disasters', label: 'Disaster Management', icon: ShieldAlert },
    { id: 'sos', label: 'SOS Management', icon: AlertOctagon },
    { id: 'rescue', label: 'Rescue Coordination', icon: LifeBuoy },
    { id: 'camps', label: 'Relief Camp Monitoring', icon: Home },
    { id: 'resources', label: 'Resource Monitoring', icon: Package },
    { id: 'reports', label: 'Reports & Analytics', icon: BarChart3 },
    { id: 'logs', label: 'Activity Logs', icon: Activity },
  ];

  // State to expand/collapse nested sub-attributes under Organization Command Hub
  const [isOrgExpanded, setIsOrgExpanded] = useState(true);

  // Nested attributes inside Organization Command Hub
  const orgSubItems = [
    { id: 'overview', label: 'Main Overview', icon: LayoutDashboard },
    { id: 'map', label: 'Map View', icon: MapPin },
    { id: 'camp_management', label: 'Camp & Admin Management', icon: Users },
    { id: 'shelters', label: 'Shelter Capacity Requests', icon: Home, badge: '585 free' },
    { id: 'supply_requests', label: 'Camp Supply Requests', icon: ClipboardList },
    { id: 'inventory', label: 'Resource Inventory', icon: Package },
    { id: 'volunteers', label: 'Volunteer Roster', icon: HeartHandshake, badge: '2' },
    { id: 'distributions', label: 'Distribution Ledger', icon: Share2 },
    { id: 'activities', label: 'Recent Activities', icon: Activity },
  ];

  // Section-based navigation items
  const orgNavGroups = [
    {
      title: 'COMMAND HUB',
      items: [
        { id: 'organization', label: 'Organization Command Hub', icon: Building2 },
        { id: 'dashboard', label: 'Operations Dashboard', icon: LayoutDashboard },
      ],
    },
    {
      title: 'FIELD LOGISTICS',
      items: [
        { id: 'resources', label: 'Resources & Warehouse', icon: Package },
        { id: 'distributions', label: 'Distribution Ledger', icon: Share2 },
        { id: 'shelters', label: 'Shelters Reference', icon: Home },
        { id: 'volunteers', label: 'Volunteer Relief Force', icon: HeartHandshake },
      ],
    },
    {
      title: 'SITUATIONAL FEED',
      items: [
        { id: 'events', label: 'Disaster Events', icon: ShieldAlert },
      ],
    },
  ];

  const standardNavGroups = [
    {
      title: 'COMMAND CENTER',
      items: [
        { id: 'dashboard', label: 'Operations Dashboard', icon: LayoutDashboard },
        { id: 'citizen', label: 'Citizen SOS & Tracking', icon: AlertOctagon, isSos: true },
      ],
    },
    {
      title: 'INCIDENTS & EMERGENCIES',
      items: [
        { id: 'events', label: 'Disaster Events', icon: ShieldAlert },
        { id: 'requests', label: 'Emergency Requests', icon: AlertTriangle },
        { id: 'incidents', label: 'Incident Reports', icon: FileText },
      ],
    },
    {
      title: 'RELIEF OPERATIONS',
      items: [
        { id: 'resources', label: 'Resources Inventory', icon: Package },
        { id: 'distributions', label: 'Distribution Ledger', icon: Share2 },
        { id: 'shelters', label: 'Emergency Shelters', icon: Home },
        { id: 'volunteers', label: 'Volunteer Relief Force', icon: HeartHandshake },
      ],
    },
  ];

  const navGroups = isOrg ? orgNavGroups : standardNavGroups;

  const handleSelect = (id) => {
    setActiveTab(id);
    if (isMobileOpen && setIsMobileOpen) {
      setIsMobileOpen(false);
    }
  };

  return (
    <>
      {/* Mobile Backdrop Overlay */}
      {isMobileOpen && (
        <div
          className="fixed inset-0 z-40 bg-black/50 backdrop-blur-xs md:hidden"
          onClick={() => setIsMobileOpen(false)}
          aria-hidden="true"
        />
      )}

      {/* Main Left Sidebar (Permanently displayed on desktop) */}
      <aside
        className={`fixed inset-y-0 left-0 z-50 flex flex-col bg-white border-r border-[#D8DEE8] w-64 md:static shrink-0 transition-transform duration-300 ease-in-out ${
          isMobileOpen ? 'translate-x-0 shadow-2xl' : '-translate-x-full md:translate-x-0'
        }`}
      >
        {/* Top Brand Header */}
        <div className="h-16 px-4 flex items-center justify-between border-b border-[#F1F5F9] shrink-0">
          <div className="flex items-center gap-3 overflow-hidden">
            <div className="w-10 h-10 rounded-xl bg-blue-600 flex items-center justify-center text-white shrink-0 shadow-sm">
              <svg
                className="w-5 h-5"
                fill="none"
                viewBox="0 0 24 24"
                stroke="currentColor"
                strokeWidth="2.5"
                strokeLinecap="round"
                strokeLinejoin="round"
              >
                <path d="M3 12h4l2 2 2.5-8 3 14 2.5-8H21" />
              </svg>
            </div>
            <div className="min-w-0">
              <h1 className="text-sm font-bold text-[#172033] leading-tight truncate">
                Disaster Relief
              </h1>
              <p className="text-[11px] text-[#5B6475] font-medium leading-tight truncate">
                Emergency Ops Command
              </p>
            </div>
          </div>

          {/* Mobile Close Button (Mobile Only) */}
          <button
            type="button"
            onClick={() => setIsMobileOpen(false)}
            className="md:hidden p-1.5 rounded-lg text-gray-500 hover:text-gray-700 hover:bg-slate-100 cursor-pointer"
          >
            <X className="w-5 h-5" />
          </button>
        </div>

        {/* Navigation Items */}
        <div className="flex-1 overflow-y-auto px-3 py-4 space-y-6">
          {isAdmin ? (
            <div className="space-y-1">
              <div className="px-3 pb-1.5 text-[10px] font-bold text-[#8896AB] tracking-wider uppercase">
                ADMIN COMMAND CENTER
              </div>
              {adminNavItems.map((item) => {
                const Icon = item.icon;
                const isActive = activeTab === 'admin' && adminSection === item.id;

                return (
                  <button
                    key={item.id}
                    type="button"
                    onClick={() => {
                      setActiveTab('admin');
                      if (setAdminSection) setAdminSection(item.id);
                      if (isMobileOpen && setIsMobileOpen) setIsMobileOpen(false);
                    }}
                    title={item.label}
                    className={`w-full flex items-center gap-3 px-3 py-2.5 rounded-xl text-xs font-medium transition cursor-pointer ${
                      isActive
                        ? 'bg-blue-600 text-white font-semibold shadow-xs'
                        : 'text-[#5B6475] hover:text-[#172033] hover:bg-slate-100'
                    }`}
                  >
                    <Icon className={`w-4 h-4 shrink-0 ${isActive ? 'text-white' : 'text-[#5B6475]'}`} />
                    <span className="truncate">{item.label}</span>
                  </button>
                );
              })}

              <button
                type="button"
                onClick={onLogout}
                title="Logout"
                className="w-full flex items-center gap-3 px-3 py-2.5 rounded-xl text-xs font-semibold text-rose-600 hover:bg-rose-50 transition cursor-pointer mt-2"
              >
                <LogOut className="w-4 h-4 shrink-0" />
                <span className="truncate">Logout</span>
              </button>
            </div>
          ) : isCampAdmin ? (
            <div className="space-y-1">
              <div className="px-3 pb-1.5 text-[10px] font-bold text-[#8896AB] tracking-wider uppercase">
                CAMP ADMIN PORTAL
              </div>
              {campNavItems.map((item) => {
                const Icon = item.icon;
                const isActive = activeTab === 'camp_admin' && campSection === item.id;

                return (
                  <button
                    key={item.id}
                    type="button"
                    onClick={() => {
                      setActiveTab('camp_admin');
                      if (setCampSection) setCampSection(item.id);
                      if (isMobileOpen && setIsMobileOpen) setIsMobileOpen(false);
                    }}
                    title={item.label}
                    className={`w-full flex items-center justify-between px-3 py-2.5 rounded-xl text-xs font-medium transition cursor-pointer ${
                      isActive
                        ? 'bg-blue-600 text-white font-semibold shadow-xs'
                        : 'text-[#5B6475] hover:text-[#172033] hover:bg-slate-100'
                    }`}
                  >
                    <span className="flex items-center gap-3 min-w-0">
                      <Icon className={`w-4 h-4 shrink-0 ${isActive ? 'text-white' : 'text-[#5B6475]'}`} />
                      <span className="truncate">{item.label}</span>
                    </span>
                    {item.id === 'sos' && campUnreadCount > 0 && (
                      <span className="px-1.5 py-0.5 rounded-full text-[10px] font-bold bg-rose-500 text-white">
                        {campUnreadCount}
                      </span>
                    )}
                  </button>
                );
              })}

              <button
                type="button"
                onClick={onLogout}
                title="Logout"
                className="w-full flex items-center gap-3 px-3 py-2.5 rounded-xl text-xs font-semibold text-rose-600 hover:bg-rose-50 transition cursor-pointer mt-2"
              >
                <LogOut className="w-4 h-4 shrink-0" />
                <span className="truncate">Logout</span>
              </button>
            </div>
          ) : isVolunteer ? (
            <div className="space-y-1">
              <div className="px-3 pb-1.5 text-[10px] font-bold text-[#8896AB] tracking-wider uppercase">
                VOLUNTEER PORTAL
              </div>
              {volunteerNavItems.map((item) => {
                const Icon = item.icon;
                const isActive = activeTab === 'volunteer' && volunteerSection === item.id;

                return (
                  <button
                    key={item.id}
                    type="button"
                    onClick={() => {
                      setActiveTab('volunteer');
                      if (setVolunteerSection) setVolunteerSection(item.id);
                      if (isMobileOpen && setIsMobileOpen) setIsMobileOpen(false);
                    }}
                    title={item.label}
                    className={`w-full flex items-center justify-between px-3 py-2.5 rounded-xl text-xs font-medium transition cursor-pointer ${
                      isActive
                        ? 'bg-blue-600 text-white font-semibold shadow-xs'
                        : 'text-[#5B6475] hover:text-[#172033] hover:bg-slate-100'
                    }`}
                  >
                    <span className="flex items-center gap-3 min-w-0">
                      <Icon className={`w-4 h-4 shrink-0 ${isActive ? 'text-white' : 'text-[#5B6475]'}`} />
                      <span className="truncate">{item.label}</span>
                    </span>
                    {item.badge && (
                      <span className="px-1.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-500 text-white">
                        {item.badge}
                      </span>
                    )}
                  </button>
                );
              })}

              <button
                type="button"
                onClick={onLogout}
                title="Logout"
                className="w-full flex items-center gap-3 px-3 py-2.5 rounded-xl text-xs font-semibold text-rose-600 hover:bg-rose-50 transition cursor-pointer mt-2"
              >
                <LogOut className="w-4 h-4 shrink-0" />
                <span className="truncate">Logout</span>
              </button>
            </div>
          ) : (
            navGroups.map((group, gIdx) => (
            <div key={gIdx} className="space-y-1">
              <div className="px-3 pb-1.5 text-[10px] font-bold text-[#8896AB] tracking-wider uppercase">
                {group.title}
              </div>
              {group.items.map((item) => {
                const Icon = item.icon;
                const isActive = activeTab === item.id;

                // 1. Citizen SOS button (distinct emergency styling)
                if (item.isSos) {
                  return (
                    <button
                      key={item.id}
                      onClick={() => handleSelect(item.id)}
                      title={item.label}
                      className={`w-full flex items-center gap-3 px-3 py-2.5 rounded-xl text-xs font-bold transition-all cursor-pointer ${
                        isActive
                          ? 'bg-rose-600 text-white shadow-md shadow-rose-600/30 ring-2 ring-rose-500/20'
                          : 'bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200'
                      }`}
                    >
                      <Icon className={`w-4 h-4 shrink-0 ${isActive ? 'text-white' : 'text-rose-600 animate-pulse'}`} />
                      <span className="truncate">{item.label}</span>
                    </button>
                  );
                }

                // 2. Organization Command Hub with NESTED ATTRIBUTES
                if (item.id === 'organization') {
                  return (
                    <div key={item.id} className="space-y-1">
                      <button
                        type="button"
                        onClick={() => {
                          handleSelect('organization');
                          setIsOrgExpanded((prev) => !prev);
                        }}
                        title={item.label}
                        className={`w-full flex items-center justify-between px-3 py-2.5 rounded-xl text-xs font-semibold transition cursor-pointer ${
                          isActive
                            ? 'bg-blue-600 text-white shadow-xs'
                            : 'text-[#5B6475] hover:text-[#172033] hover:bg-slate-100'
                        }`}
                      >
                        <div className="flex items-center gap-3 min-w-0">
                          <Icon className={`w-4 h-4 shrink-0 ${isActive ? 'text-white' : 'text-[#5B6475]'}`} />
                          <span className="truncate">{item.label}</span>
                        </div>
                        <ChevronDown
                          className={`w-3.5 h-3.5 transition-transform duration-200 ${
                            isOrgExpanded ? 'rotate-180' : ''
                          }`}
                        />
                      </button>

                      {/* Nested Attributes inside Organization Command Hub */}
                      {isOrgExpanded && (
                        <div className="pl-3 pr-1 py-1 space-y-1 border-l-2 border-blue-100 ml-4 my-1">
                          {orgSubItems.map((sub) => {
                            const SubIcon = sub.icon;
                            const isSubActive = activeTab === 'organization' && orgActiveSection === sub.id;

                            return (
                              <button
                                key={sub.id}
                                type="button"
                                onClick={() => {
                                  setActiveTab('organization');
                                  if (setOrgActiveSection) {
                                    setOrgActiveSection(sub.id);
                                  }
                                  if (isMobileOpen && setIsMobileOpen) {
                                    setIsMobileOpen(false);
                                  }
                                }}
                                className={`w-full flex items-center justify-between px-2.5 py-1.5 rounded-lg text-xs transition cursor-pointer ${
                                  isSubActive
                                    ? 'bg-blue-50 text-blue-700 font-bold border border-blue-200'
                                    : 'text-[#5B6475] hover:text-[#172033] hover:bg-slate-50 font-medium'
                                }`}
                              >
                                <div className="flex items-center gap-2 min-w-0">
                                  <SubIcon className={`w-3.5 h-3.5 shrink-0 ${isSubActive ? 'text-blue-600' : 'text-[#5B6475]'}`} />
                                  <span className="truncate">{sub.label}</span>
                                </div>
                                {sub.badge && (
                                  <span
                                    className={`text-[10px] font-bold px-1.5 py-0.2 rounded ${
                                      isSubActive
                                        ? 'bg-blue-200/80 text-blue-900'
                                        : 'bg-slate-100 text-[#5B6475]'
                                    }`}
                                  >
                                    {sub.badge}
                                  </span>
                                )}
                              </button>
                            );
                          })}
                        </div>
                      )}
                    </div>
                  );
                }

                // 3. Standard Navigation Item
                return (
                  <button
                    key={item.id}
                    onClick={() => handleSelect(item.id)}
                    title={item.label}
                    className={`w-full flex items-center gap-3 px-3 py-2.5 rounded-xl text-xs font-medium transition cursor-pointer ${
                      isActive
                        ? 'bg-blue-600 text-white font-semibold shadow-xs'
                        : 'text-[#5B6475] hover:text-[#172033] hover:bg-slate-100'
                    }`}
                  >
                    <Icon className={`w-4 h-4 shrink-0 ${isActive ? 'text-white' : 'text-[#5B6475]'}`} />
                    <span className="truncate">{item.label}</span>
                  </button>
                );
              })}
            </div>
          ))
          )}
        </div>

        {/* Sidebar Footer: User Card + Live DB Status */}
        <div className="p-3 border-t border-[#F1F5F9] bg-[#FAFBFD] shrink-0 space-y-2">
          {/* Live DB indicator */}
          <div className="flex items-center justify-between px-2 py-1 text-[11px] text-[#5B6475]">
            <span className="flex items-center gap-1.5 font-medium">
              <span className="w-2 h-2 rounded-full bg-emerald-500 animate-pulse" />
              Live Cloud MySQL
            </span>
            <span className="text-[10px] uppercase font-bold text-emerald-700 bg-emerald-50 px-1.5 py-0.5 rounded border border-emerald-200">
              Connected
            </span>
          </div>

          {/* User Profile Capsule */}
          {user ? (
            <div className="flex items-center justify-between p-2 rounded-xl bg-white border border-[#D8DEE8]">
              <div className="flex items-center gap-2 min-w-0">
                <div
                  className={`w-7 h-7 rounded-lg flex items-center justify-center text-white shrink-0 text-xs shadow-xs ${
                    isAdmin ? 'bg-blue-600' : 'bg-emerald-600'
                  }`}
                  title={user.name}
                >
                  {isAdmin ? <ShieldCheck className="w-3.5 h-3.5" /> : <Building2 className="w-3.5 h-3.5" />}
                </div>
                <div className="min-w-0">
                  <p className="text-xs font-bold text-[#172033] truncate leading-tight">
                    {user.name}
                  </p>
                  <p className="text-[10px] text-[#5B6475] truncate mt-0.5">
                    {isAdmin
                      ? 'System Administrator'
                      : isCampAdmin
                      ? user.shelter?.shelter_name || 'Camp Operations'
                      : isVolunteer
                      ? user.volunteer_code || user.shelter?.shelter_name || 'Field Volunteer'
                      : user.organization?.name || 'Field Coordinator'}
                  </p>
                </div>
              </div>

              <button
                type="button"
                onClick={onLogout}
                title="Sign out"
                className="p-1 rounded-lg text-rose-600 hover:bg-rose-50 transition cursor-pointer shrink-0"
              >
                <LogOut className="w-4 h-4" />
              </button>
            </div>
          ) : (
            <button
              type="button"
              onClick={onOpenLogin}
              title="Sign In to Portal"
              className="w-full flex items-center justify-center gap-2 py-2 px-3 rounded-xl text-xs font-bold bg-blue-600 hover:bg-blue-700 text-white shadow-xs transition cursor-pointer"
            >
              <LogIn className="w-4 h-4 shrink-0" />
              <span>Sign In</span>
            </button>
          )}
        </div>
      </aside>
    </>
  );
}

export default Sidebar;
