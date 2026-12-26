import { Navigate, Route, Routes, useLocation, useParams } from "react-router-dom";
import LoginPage from "./pages/LoginPage.jsx";
import RegisterPage from "./pages/RegisterPage.jsx";
import ForgotPasswordPage from "./pages/ForgotPasswordPage.jsx";
import ResetPasswordPage from "./pages/ResetPasswordPage.jsx";
import DashboardPage from "./pages/DashboardPage.jsx";
import ProfilePage from "./pages/ProfilePage.jsx";
import EditProfilePage from "./pages/EditProfilePage.jsx";
import GroupsPage from "./pages/GroupsPage.jsx";
import GroupPage from "./pages/GroupPage.jsx";
import GroupFormPage from "./pages/GroupFormPage.jsx";
import GroupChatPage from "./pages/GroupChatPage.jsx";
import MessagesPage from "./pages/MessagesPage.jsx";
import RessourcesPage from "./pages/RessourcesPage.jsx";
import RessourcePage from "./pages/RessourcePage.jsx";
import AssistantPage from "./pages/AssistantPage.jsx";
import EvenementsPage from "./pages/EvenementsPage.jsx";
import EvenementPage from "./pages/EvenementPage.jsx";
import NotificationsPage from "./pages/NotificationsPage.jsx";
import SearchPage from "./pages/SearchPage.jsx";
import AdminLayout from "./pages/admin/AdminLayout.jsx";
import AdminDashboardPage from "./pages/admin/AdminDashboardPage.jsx";
import AdminStudentsPage from "./pages/admin/AdminStudentsPage.jsx";
import AdminAnnouncePage from "./pages/admin/AdminAnnouncePage.jsx";
import { AdminCommentsPage, AdminEventsPage, AdminGroupsPage, AdminMessagesPage, AdminRessourcesPage } from "./pages/admin/AdminContentPages.jsx";
import NotificationsProvider from "./components/layout/NotificationsProvider.jsx";
import AppLayout from "./components/layout/AppLayout.jsx";
import CurrentUserProvider from "./components/layout/CurrentUserProvider.jsx";
import { GuestRoute, ProtectedRoute } from "./components/ProtectedRoute.jsx";

// Old links like /#inscription keep working.
const LEGACY_HASHES = {
  "#inscription": "/inscription",
  "#connexion": "/connexion",
  "#mot-de-passe-oublie": "/mot-de-passe-oublie",
};

/** A fresh chat (state, connection) for each group: switching group remounts the page. */
function GroupChatRoute() {
  const { id } = useParams();
  return <GroupChatPage key={id} />;
}

/** "/" → /connexion, or the page named by a legacy hash (/#inscription → /inscription). */
function RootRedirect() {
  const { hash } = useLocation();
  return <Navigate to={LEGACY_HASHES[hash] ?? "/connexion"} replace />;
}

export default function App() {
  return (
    <Routes>
      <Route path="/" element={<RootRedirect />} />

      {/* Public pages */}
      <Route path="/connexion" element={<GuestRoute><LoginPage /></GuestRoute>} />
      <Route path="/inscription" element={<GuestRoute><RegisterPage /></GuestRoute>} />
      <Route path="/mot-de-passe-oublie" element={<ForgotPasswordPage />} />
      {/* Opened from the email link: /reset-password#token=... */}
      <Route path="/reset-password" element={<ResetPasswordPage />} />

      {/* Pages after login: JWT required, shared sidebar + top bar */}
      <Route
        element={
          <ProtectedRoute>
            <CurrentUserProvider>
              <NotificationsProvider>
                <AppLayout />
              </NotificationsProvider>
            </CurrentUserProvider>
          </ProtectedRoute>
        }
      >
        <Route path="/accueil" element={<DashboardPage />} />
        <Route path="/profil" element={<ProfilePage />} />
        <Route path="/profil/modifier" element={<EditProfilePage />} />
        <Route path="/etudiants/:id" element={<ProfilePage />} />
        <Route path="/groupes" element={<GroupsPage />} />
        <Route path="/groupes/nouveau" element={<GroupFormPage />} />
        <Route path="/groupes/:id" element={<GroupPage />} />
        <Route path="/groupes/:id/modifier" element={<GroupFormPage />} />
        <Route path="/groupes/:id/discussion" element={<GroupChatRoute />} />
        <Route path="/messages" element={<MessagesPage />} />
        <Route path="/ressources" element={<RessourcesPage />} />
        <Route path="/ressources/:id" element={<RessourcePage />} />
        <Route path="/assistant" element={<AssistantPage />} />
        <Route path="/evenements" element={<EvenementsPage />} />
        <Route path="/evenements/:id" element={<EvenementPage />} />
        <Route path="/notifications" element={<NotificationsPage />} />
        <Route path="/recherche" element={<SearchPage />} />
        {/* Administration (ROLE_ADMIN): AdminLayout sends other accounts back to /accueil */}
        <Route path="/admin" element={<AdminLayout />}>
          <Route index element={<AdminDashboardPage />} />
          <Route path="etudiants" element={<AdminStudentsPage />} />
          <Route path="groupes" element={<AdminGroupsPage />} />
          <Route path="ressources" element={<AdminRessourcesPage />} />
          <Route path="evenements" element={<AdminEventsPage />} />
          <Route path="messages" element={<AdminMessagesPage />} />
          <Route path="commentaires" element={<AdminCommentsPage />} />
          <Route path="annonces" element={<AdminAnnouncePage />} />
        </Route>
      </Route>

      <Route path="*" element={<Navigate to="/connexion" replace />} />
    </Routes>
  );
}
