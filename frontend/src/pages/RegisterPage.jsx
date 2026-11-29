import { useEffect } from "react";
import HeroPanel from "../components/HeroPanel.jsx";
import RegisterForm from "../components/RegisterForm.jsx";
import "./LoginPage.css";

export default function RegisterPage() {
  useEffect(() => {
    document.title = "StudyConnect – Inscription";
  }, []);

  return (
    <main className="login-page">
      <HeroPanel />
      <RegisterForm />
    </main>
  );
}
