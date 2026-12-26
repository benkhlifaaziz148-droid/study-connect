import { Navigate, NavLink, Outlet } from "react-router-dom";
import { useCurrentUser } from "../../context/currentUser.js";
import { ShieldIcon } from "../../components/Icons.jsx";
import "../../components/admin/Admin.css";

const TABS = [
  ["/admin", "Tableau de bord", true],
  ["/admin/etudiants", "Étudiants"],
  ["/admin/groupes", "Groupes"],
  ["/admin/ressources", "Ressources"],
  ["/admin/evenements", "Événements"],
  ["/admin/messages", "Messages"],
  ["/admin/commentaires", "Commentaires"],
  ["/admin/annonces", "Annonce"],
];

/** /admin/* — administrators only (the API checks ROLE_ADMIN too: this guard is only for the display). */
export default function AdminLayout() {
  const { user } = useCurrentUser();
  if (!user.estAdmin) return <Navigate to="/accueil" replace />;

  return (
    <div className="adm">
      <header className="adm__head">
        <span className="adm__badge" aria-hidden="true">
          <ShieldIcon width={18} height={18} />
        </span>
        <div>
          <h1>Administration</h1>
          <p>Consulter et gérer les comptes et tout le contenu de StudyConnect.</p>
        </div>
      </header>
      <nav className="adm__tabs" aria-label="Sections de l’administration">
        {TABS.map(([to, label, end]) => (
          <NavLink key={to} to={to} end={end} className={({ isActive }) => `adm__tab ${isActive ? "is-active" : ""}`}>
            {label}
          </NavLink>
        ))}
      </nav>
      <Outlet />
    </div>
  );
}
