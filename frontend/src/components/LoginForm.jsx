import { useState } from "react";
import { Link, useLocation, useNavigate, useSearchParams } from "react-router-dom";
import InputField from "./InputField.jsx";
import DemoNotice from "./DemoNotice.jsx";
import { MailIcon, LockIcon, EyeIcon, EyeOffIcon } from "./Icons.jsx";
import { login } from "../api/auth.js";
import { parseApiError } from "../api/client.js";
import "./LoginForm.css";

// Demo account (created in the database, see backend README / Postman collection).
const DEMO = { email: "demo@isetr.tn", password: "Demo-Rades-2026!" };

export default function LoginForm() {
  const navigate = useNavigate();
  // Set by the inscription page after a successful registration.
  const { state } = useLocation();
  // ?expired=1 is added when the token expired while using the app.
  const [params] = useSearchParams();
  const [email, setEmail] = useState(state?.email ?? "");
  const [password, setPassword] = useState("");
  const [showPassword, setShowPassword] = useState(false);
  const [remember, setRemember] = useState(true);
  const [error, setError] = useState("");
  const [loading, setLoading] = useState(false);

  const handleSubmit = async (e) => {
    e.preventDefault();
    setError("");
    if (!email.trim() || !password) {
      setError("Saisissez votre email et votre mot de passe.");
      return;
    }

    setLoading(true);
    try {
      await login(email.trim().toLowerCase(), password, remember);
      // Go back to the page the student wanted, or to the home page.
      navigate(state?.from ?? "/accueil", { replace: true });
    } catch (err) {
      const { status, message } = parseApiError(err);
      setError(status === 401 && !/suspendu/i.test(message) ? "Email ou mot de passe incorrect." : message);
      setLoading(false);
    }
  };

  return (
    <section className="login">
      <form className="login__form" onSubmit={handleSubmit} noValidate>
        <h2 className="login__title">Connexion</h2>
        <p className="login__lead">
          Connectez-vous avec votre adresse universitaire.
        </p>

        {state?.registered && (
          <div className="alert alert-success login__alert" role="status">
            <strong>Compte créé avec succès !</strong> Connectez-vous avec votre email et votre mot de passe.
          </div>
        )}
        {state?.passwordReset && (
          <div className="alert alert-success login__alert" role="status">
            <strong>Mot de passe modifié !</strong> Connectez-vous avec votre nouveau mot de passe.
          </div>
        )}
        {params.get("expired") && !state?.registered && (
          <div className="alert alert-warning login__alert" role="status">
            Votre session a expiré. Reconnectez-vous.
          </div>
        )}
        {error && (
          <div className="alert alert-danger login__alert" role="alert">
            {error}
          </div>
        )}

        <div className="login__fields">
          <InputField
            label="Adresse email"
            type="email"
            name="email"
            autoComplete="email"
            placeholder="prenom.nom@isetr.tn"
            icon={<MailIcon width={14} height={14} />}
            value={email}
            onChange={(e) => setEmail(e.target.value)}
            required
          />
          <InputField
            label="Mot de passe"
            type={showPassword ? "text" : "password"}
            name="password"
            autoComplete="current-password"
            placeholder="Votre mot de passe"
            icon={<LockIcon width={14} height={14} />}
            value={password}
            onChange={(e) => setPassword(e.target.value)}
            required
            trailing={
              <button
                type="button"
                className="login__eye"
                onClick={() => setShowPassword((v) => !v)}
                aria-label={
                  showPassword
                    ? "Masquer le mot de passe"
                    : "Afficher le mot de passe"
                }
              >
                {showPassword ? (
                  <EyeOffIcon width={15} height={15} />
                ) : (
                  <EyeIcon width={15} height={15} />
                )}
              </button>
            }
          />
        </div>

        <div className="login__row">
          <label className="login__remember">
            <input
              type="checkbox"
              checked={remember}
              onChange={(e) => setRemember(e.target.checked)}
            />
            Rester connecté
          </label>
          <Link to="/mot-de-passe-oublie" className="login__link">
            Mot de passe oublié ?
          </Link>
        </div>

        <button type="submit" className="login__submit register__submit" disabled={loading}>
          {loading && <span className="spinner-border spinner-border-sm me-2" aria-hidden="true" />}
          {loading ? "Connexion…" : "Se connecter"}
        </button>

        <p className="login__signup">
          Pas encore de compte ?{" "}
          <Link to="/inscription" className="login__link">
            Créer un compte
          </Link>
        </p>

        {import.meta.env.VITE_DEMO !== "0" && <DemoNotice {...DEMO} />}
      </form>
    </section>
  );
}
