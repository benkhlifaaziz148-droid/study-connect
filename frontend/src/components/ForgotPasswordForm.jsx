import { useState } from "react";
import { Link } from "react-router-dom";
import InputField from "./InputField.jsx";
import { MailIcon, ArrowLeftIcon, CheckIcon } from "./Icons.jsx";
import { forgotPassword } from "../api/auth.js";
import { parseApiError } from "../api/client.js";
import "./LoginForm.css";
import "./PasswordForms.css";

const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;

/**
 * Step 1 of reinitialiserMotDePasse(): the student types their email,
 * the backend emails a one-time link (valid 30 minutes) via Symfony Mailer.
 */
export default function ForgotPasswordForm() {
  const [email, setEmail] = useState("");
  const [error, setError] = useState("");
  const [sentTo, setSentTo] = useState("");
  const [loading, setLoading] = useState(false);

  const send = async (e) => {
    e?.preventDefault();
    const value = email.trim().toLowerCase();
    if (!EMAIL_RE.test(value)) {
      setError("L’adresse email n’est pas valide.");
      return;
    }

    setError("");
    setLoading(true);
    try {
      await forgotPassword(value);
      setSentTo(value);
    } catch (err) {
      const { fields, message } = parseApiError(err);
      setSentTo("");
      setError(fields.email || message);
    } finally {
      setLoading(false);
    }
  };

  return (
    <section className="login">
      <form className="login__form" onSubmit={send} noValidate>
        <Link to="/connexion" className="pw__back">
          <ArrowLeftIcon width={13} height={13} />
          Retour à la connexion
        </Link>

        <h2 className="login__title">Mot de passe oublié</h2>
        <p className="login__lead">
          Saisissez votre adresse email. Nous vous enverrons un lien pour choisir un nouveau mot de passe.
        </p>

        <div className="login__fields">
          <InputField
            label="Adresse email"
            type="email"
            name="email"
            autoComplete="email"
            placeholder="prenom.nom@isetr.tn"
            icon={<MailIcon width={14} height={14} />}
            value={email}
            onChange={(e) => {
              setEmail(e.target.value);
              setError("");
            }}
            status={error ? "invalid" : undefined}
            hint={error}
            autoFocus
            required
          />
        </div>

        <button type="submit" className="login__submit pw__submit" disabled={loading}>
          {loading && <span className="spinner-border spinner-border-sm me-2" aria-hidden="true" />}
          {loading ? "Envoi en cours…" : "Envoyer le lien"}
        </button>

        {sentTo && (
          <div className="pw__success" role="status">
            <span className="pw__success-icon" aria-hidden="true">
              <CheckIcon width={11} height={11} />
            </span>
            <div>
              <strong>Lien envoyé</strong>
              <p>
                Consultez la boîte {sentTo}. Le lien reste valable 30 minutes. Pensez à vérifier les courriers
                indésirables.
              </p>
            </div>
          </div>
        )}

        {sentTo && (
          <p className="pw__resend">
            Vous n’avez rien reçu ?{" "}
            <button type="button" className="pw__link" onClick={send} disabled={loading}>
              Renvoyer le lien
            </button>
          </p>
        )}
      </form>
    </section>
  );
}
