import { useEffect, useRef, useState } from "react";
import { Link, NavLink, Outlet, useLocation } from "react-router-dom";
import Logo from "../Logo.jsx";
import Avatar from "../profile/Avatar.jsx";
import {
  DashboardIcon,
  UsersIcon,
  MessageIcon,
  FileIcon,
  CalendarIcon,
  BellIcon,
  UserIcon,
  LogoutIcon,
  SearchIcon,
  ChevronDownIcon,
  MenuIcon,
  CloseIcon,
  ShieldIcon,
  SparklesIcon,
} from "../Icons.jsx";
import { useCurrentUser } from "../../context/currentUser.js";
import { useNotifications } from "../../context/notifications.js";
import NotificationBell from "../notifications/NotificationBell.jsx";
import GlobalSearch from "../search/GlobalSearch.jsx";
import { filiereLabel, fullName, groupColor } from "../../utils/labels.js";
import "./AppLayout.css";

// Modules without a page yet are shown but disabled ("Bientôt"); badge = unread notifications count.
const NAV = [
  { to: "/accueil", label: "Tableau de bord", icon: DashboardIcon },
  { to: "/groupes", label: "Groupes", icon: UsersIcon },
  { to: "/messages", label: "Messages", icon: MessageIcon },
  { to: "/ressources", label: "Ressources", icon: FileIcon },
  { to: "/assistant", label: "Assistant IA", icon: SparklesIcon },
  { to: "/evenements", label: "Événements", icon: CalendarIcon },
  { to: "/notifications", label: "Notifications", icon: BellIcon, badge: true },
  { to: "/profil", label: "Profil", icon: UserIcon },
];

/** Layout of every page after login (design "04-tableau-de-bord"). */
export default function AppLayout() {
  const { user, logout, myGroups } = useCurrentUser();
  const { nonLues } = useNotifications();
  const location = useLocation();
  const [menuOpen, setMenuOpen] = useState(false); // mobile sidebar
  const [userMenuOpen, setUserMenuOpen] = useState(false);
  const userMenuRef = useRef(null);

  // Close menus when the page changes.
  const [lastPath, setLastPath] = useState(location.pathname);
  if (lastPath !== location.pathname) {
    setLastPath(location.pathname);
    setMenuOpen(false);
    setUserMenuOpen(false);
  }

  // Close the user menu on outside click / Escape.
  useEffect(() => {
    if (!userMenuOpen) return undefined;
    const onClick = (e) => !userMenuRef.current?.contains(e.target) && setUserMenuOpen(false);
    const onKey = (e) => e.key === "Escape" && setUserMenuOpen(false);
    document.addEventListener("mousedown", onClick);
    document.addEventListener("keydown", onKey);
    return () => {
      document.removeEventListener("mousedown", onClick);
      document.removeEventListener("keydown", onKey);
    };
  }, [userMenuOpen]);

  return (
    <div className={`shell ${menuOpen ? "is-menu-open" : ""}`}>
      <aside className="shell__sidebar" aria-label="Navigation principale">
        <div className="shell__brand">
          <Link to="/accueil" className="shell__logo">
            <Logo />
          </Link>
          <button type="button" className="shell__close" onClick={() => setMenuOpen(false)} aria-label="Fermer le menu">
            <CloseIcon width={18} height={18} />
          </button>
        </div>

        <nav className="shell__nav">
          {user.estAdmin && (
            <NavLink to="/admin" className={({ isActive }) => `shell__link shell__link--admin ${isActive ? "is-active" : ""}`}>
              <ShieldIcon width={16} height={16} />
              Administration
            </NavLink>
          )}
          {NAV.map(({ to, label, icon: Icon, badge }) =>
            to ? (
              <NavLink key={label} to={to} className={({ isActive }) => `shell__link ${isActive ? "is-active" : ""}`}>
                <Icon width={16} height={16} />
                {label}
                {badge && nonLues > 0 && <span className="shell__count">{nonLues > 99 ? "99+" : nonLues}</span>}
              </NavLink>
            ) : (
              <span key={label} className="shell__link is-disabled" aria-disabled="true" title="Bientôt disponible">
                <Icon width={16} height={16} />
                {label}
                <small className="shell__soon">Bientôt</small>
              </span>
            ),
          )}
        </nav>

        <div className="shell__groups">
          <span className="shell__groups-title">Mes groupes</span>
          {myGroups.length === 0 ? (
            <p className="shell__groups-empty">
              Aucun groupe pour le moment. <Link to="/groupes">En trouver un</Link>
            </p>
          ) : (
            <ul className="shell__groups-list">
              {myGroups.map((g) => (
                <li key={g.id}>
                  <NavLink to={`/groupes/${g.id}`} className={({ isActive }) => (isActive ? "is-active" : "")} title={g.nom}>
                    <i style={{ background: groupColor(g.id) }} aria-hidden="true" />
                    <span>{g.nom}</span>
                  </NavLink>
                </li>
              ))}
            </ul>
          )}
        </div>

        <button type="button" className="shell__logout" onClick={logout}>
          <LogoutIcon width={16} height={16} />
          Se déconnecter
        </button>
      </aside>

      <div className="shell__backdrop" onClick={() => setMenuOpen(false)} aria-hidden="true" />

      <div className="shell__main">
        <header className="shell__topbar">
          <button type="button" className="shell__burger" onClick={() => setMenuOpen(true)} aria-label="Ouvrir le menu">
            <MenuIcon width={18} height={18} />
          </button>

          <GlobalSearch />

          <div className="shell__actions">
            <Link to="/recherche" className="gsearch-mobile" aria-label="Rechercher">
              <SearchIcon width={16} height={16} />
            </Link>
            <NotificationBell />

            <div className="shell__user" ref={userMenuRef}>
              <button
                type="button"
                className="shell__user-btn"
                onClick={() => setUserMenuOpen((v) => !v)}
                aria-haspopup="menu"
                aria-expanded={userMenuOpen}
              >
                <Avatar etudiant={user} size={32} />
                <span className="shell__user-text">
                  <strong>{fullName(user)}</strong>
                  <small>
                    {user.annee} {filiereLabel(user.filiere)}
                  </small>
                </span>
                <ChevronDownIcon width={14} height={14} />
              </button>

              {userMenuOpen && (
                <div className="shell__menu" role="menu">
                  <Link to="/profil" className="shell__menu-item" role="menuitem">
                    Mon profil
                  </Link>
                  <Link to="/profil/modifier" className="shell__menu-item" role="menuitem">
                    Modifier mon profil
                  </Link>
                  <button type="button" className="shell__menu-item is-danger" role="menuitem" onClick={logout}>
                    Se déconnecter
                  </button>
                </div>
              )}
            </div>
          </div>
        </header>

        <main className="shell__content">
          <Outlet />
        </main>
      </div>
    </div>
  );
}
