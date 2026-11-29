import { useEffect } from "react";
import { Navigate, useLocation } from "react-router-dom";
import HeroPanel from "../components/HeroPanel.jsx";
import LoginForm from "../components/LoginForm.jsx";
import "./LoginPage.css";

export default function LoginPage() {
  const { hash } = useLocation();

  useEffect(() => {
    document.title = "StudyConnect – Connexion";
  }, []);

  // Old link /connexion#mot-de-passe-oublie → the dedicated page.
  if (hash === "#mot-de-passe-oublie") {
    return <Navigate to="/mot-de-passe-oublie" replace />;
  }

  return (
    <main className="login-page">
      <HeroPanel />
      <LoginForm />
    </main>
  );
}
