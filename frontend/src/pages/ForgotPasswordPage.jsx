import { useEffect } from "react";
import HeroPanel from "../components/HeroPanel.jsx";
import ForgotPasswordForm from "../components/ForgotPasswordForm.jsx";
import "./LoginPage.css";

export default function ForgotPasswordPage() {
  useEffect(() => {
    document.title = "StudyConnect – Mot de passe oublié";
  }, []);

  return (
    <main className="login-page">
      <HeroPanel />
      <ForgotPasswordForm />
    </main>
  );
}
