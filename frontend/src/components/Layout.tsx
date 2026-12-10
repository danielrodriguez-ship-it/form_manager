import { installation } from '../installation';
import { Link, Outlet, useLocation } from 'react-router-dom';
import { Files, LogOut, PanelLeftClose, PanelLeftOpen, Menu, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { useSession } from '../session';

// '#main' would be read as a route by the hash router: move focus programmatically instead.
function SkipLink() {
  return <a href="#" className="skip-link" onClick={e => { e.preventDefault(); const main = document.getElementById('main'); if (main) { main.tabIndex = -1; main.focus(); } }}>Skip to content</a>;
}
export function Layout() {
  const { actor } = useSession(); const { pathname } = useLocation();
  const [menu, setMenu] = useState(false); const [collapsed, setCollapsed] = useState(false);
  const menuButton = useRef<HTMLButtonElement>(null); const closeButton = useRef<HTMLButtonElement>(null); const sidebar = useRef<HTMLElement>(null);
  const wasOpen = useRef(false);
  useEffect(() => { if (menu) closeButton.current?.focus(); else if (wasOpen.current) menuButton.current?.focus(); wasOpen.current = menu; }, [menu]);
  function closeMenu() { setMenu(false); }
  const publicPage = !actor || pathname.startsWith('/apply/') || pathname === '/login';
  if (publicPage) return <><SkipLink /><Outlet /></>;
  const officer = actor.role === 'ADMIN';
  return <div className={`workspace ${collapsed ? 'sidebar-collapsed' : ''}`}>
    <SkipLink />
    <aside id="workspace-navigation" ref={sidebar} className={`sidebar ${menu ? 'is-open' : ''}`} aria-label="Workspace navigation" onKeyDown={e => {
      if (!menu) return;
      if (e.key === 'Escape') { e.preventDefault(); closeMenu(); }
      if (e.key === 'Tab') {
        const items = [...(sidebar.current?.querySelectorAll<HTMLElement>('a, button') || [])].filter(el => el.getClientRects().length && getComputedStyle(el).display !== 'none');
        if (e.shiftKey && document.activeElement === items[0]) { e.preventDefault(); items.at(-1)?.focus(); }
        else if (!e.shiftKey && document.activeElement === items.at(-1)) { e.preventDefault(); items[0]?.focus(); }
      }
    }}>
      <div className="brand"><span className="brand-symbol" aria-hidden="true">{installation.brand_mark}</span><div className="brand-copy"><strong>{installation.name}</strong><span>{installation.provider}</span></div><button ref={closeButton} className="mobile-only icon-btn" aria-label="Close navigation" onClick={closeMenu}><X size={18} /></button></div>
      <div className="nav-caption">WORKSPACE</div>
      <nav>{actor.role !== 'PROVIDER' && <Link className={`nav-item ${pathname === '/' || pathname.startsWith('/applications/') ? 'active' : ''}`} aria-current={pathname === '/' || pathname.startsWith('/applications/') ? 'page' : undefined} title={officer ? 'Applications' : 'My application'} onClick={() => setMenu(false)} to={actor.user_id ? '/' : `/applications/${actor.application_id}`}><Files size={18} /><span className="nav-label">{actor.user_id ? 'Applications' : 'My application'}</span></Link>}{(officer || actor.role === 'PROVIDER') && <Link className={`nav-item ${pathname === '/users' ? 'active' : ''}`} aria-current={pathname === '/users' ? 'page' : undefined} to="/users" onClick={closeMenu}><Files size={18} /><span className="nav-label">Users</span></Link>}{actor.user_id && <Link className={`nav-item ${pathname === '/profile' ? 'active' : ''}`} aria-current={pathname === '/profile' ? 'page' : undefined} to="/profile" onClick={closeMenu}><Files size={18} /><span className="nav-label">My account</span></Link>}</nav>
      <div className="sidebar-bottom"><button className="sidebar-toggle" aria-label={collapsed ? 'Expand navigation' : 'Collapse navigation'} aria-expanded={!collapsed} onClick={() => setCollapsed(v => !v)}>{collapsed ? <PanelLeftOpen size={18} /> : <PanelLeftClose size={18} />}<span className="nav-label">Collapse navigation</span></button><div className="sidebar-role"><div className="role-copy"><strong>{actor.role === 'PROVIDER' ? 'Provider' : officer ? 'Administrator' : actor.user_id ? 'Offerer' : 'Applicant'}</strong><small>Private session</small></div><Link to="/logout" aria-label="Sign out" title="Sign out" className="icon-btn"><LogOut size={18} /></Link></div></div>
    </aside>
    {menu && <button className="menu-backdrop" aria-label="Close navigation" tabIndex={-1} onClick={closeMenu} />}
    <div className="workspace-content" inert={menu || undefined}><header className="topbar"><button ref={menuButton} className="mobile-only icon-btn" aria-label="Open navigation" aria-expanded={menu} aria-controls="workspace-navigation" onClick={() => setMenu(true)}><Menu size={20} /></button><div className="breadcrumb"><span>{installation.name}</span><span aria-hidden="true">/</span><strong>{pathname === '/users' ? 'Users' : pathname === '/profile' ? 'My account' : pathname.startsWith('/applications/') ? 'Application details' : 'Applications'}</strong></div><span className="secure-label">{actor.role === 'PROVIDER' ? 'Provider workspace' : officer ? 'Administrator workspace' : 'Applicant workspace'}</span></header><Outlet /><footer className="workspace-footer"><span>{installation.name} · {installation.provider}</span><span>Private workspace</span></footer></div>
  </div>;
}
