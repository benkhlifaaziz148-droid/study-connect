import { useEffect } from "react";
import HeroPanel from "../components/HeroPanel.jsx";
import ResetPasswordForm from "../components/ResetPasswordForm.jsx";
import "./LoginPage.css";

export default function ResetPasswordPage() {
  useEffect(() => {
    document.title = "StudyConnect – Nouveau mot de passe";
  }, []);

  return (
    <main className="login-page">
      <HeroPanel />
      <ResetPasswordForm />
    </main>
  );
}
