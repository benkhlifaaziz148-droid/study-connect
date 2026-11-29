import { useEffect, useRef, useState } from "react";
import { Link, useNavigate } from "react-router-dom";
import InputField from "./InputField.jsx";
import PasswordStrength from "./PasswordStrength.jsx";
import { LockIcon, EyeIcon, EyeOffIcon, ArrowLeftIcon } from "./Icons.jsx";
import { resetPassword } from "../api/auth.js";
import { parseApiError } from "../api/client.js";
import { isPasswordStrong, PASSWORD_RULES } from "../utils/password.js";
import "./LoginForm.css";
import "./PasswordForms.css";

const TOKEN_RE = /^[a-f0-9]{64}$/;

/**
 * Reads the token from the email link. New links use the URL fragment (#token=...), which the
 * browser never sends to the server (so it is not written in server logs or Referer headers).
 * Old links with ?token=... still work.
 */
function readTokenFromUrl() {
  const fromHash = new URLSearchParams(window.location.hash.slice(1)).get("token");
  const fromQuery = new URLSearchParams(window.location.search).get("token");
  return fromHash || fromQuery || "";
}

/**
 * Step 2 of reinitialiserMotDePasse(): opened from the email link,
 * the student chooses a new password.
 */
export default function ResetPasswordForm() {
  const navigate = useNavigate();
  // Read from the link, then kept only in memory.
  const [token, setToken] = useState(readTokenFromUrl);

  const [password, setPassword] = useState("");
  const [confirm, setConfirm] = useState("");
  const [show, setShow] = useState(false);
  const [submitted, setSubmitted] = useState(false);
  const [error, setError] = useState("");
  const [linkInvalid, setLinkInvalid] = useState(!TOKEN_RE.test(token));
  const [loading, setLoading] = useState(false);
  const passwordRef = useRef(null);

  // Remove the token from the address bar and browser history as soon as the page opens.
  // Also handles a second email link opened while this page is already open (only the #... changes).
  useEffect(() => {
    const clean = () => {
      if (window.location.hash || window.location.search) navigate("/reset-password", { replace: true });
    };
    const onHashChange = () => {
      const next = readTokenFromUrl();
      if (next) {
        setToken(next);
        setLinkInvalid(!TOKEN_RE.test(next));
        setError("");
      }
      clean();
    };
    clean();
    window.addEventListener("hashchange", onHashChange);
    return () => window.removeEventListener("hashchange", onHashChange);
  }, [navigate]);

  const missing = PASSWORD_RULES.filter((r) => !r.test(password));
  const passwordError =
    submitted && !password
      ? "Le mot de passe est obligatoire."
      : submitted && missing.length > 0
        ? "Mot de passe trop faible (voir ce qu’il manque ci-dessous)."
        : "";
  const confirmError =
    submitted && !confirm
      ? "Confirmez le mot de passe."
      : submitted && confirm !== password
        ? "Les deux mots de passe ne sont pas identiques."
        : "";

  const handleSubmit = async (e) => {
    e.preventDefault();
    setSubmitted(true);
    setError("");

    if (!isPasswordStrong(password) || confirm !== password) {
      setError("Corrigez les champs en rouge pour continuer.");
      if (!isPasswordStrong(password)) passwordRef.current?.focus();
      return;
    }

    setLoading(true);
    try {
      await resetPassword(token, password);
      navigate("/connexion", { replace: true, state: { passwordReset: true } });
    } catch (err) {
      const { status, fields, message } = parseApiError(err);
      if (status === 400) setLinkInvalid(true);
      else setError(fields.password || fields.token || message);
      setLoading(false);
    }
  };

  const eye = (
    <button
      type="button"
      className="login__eye"
      onClick={() => setShow((v) => !v)}
      aria-label={show ? "Masquer le mot de passe" : "Afficher le mot de passe"}
    >
      {show ? <EyeOffIcon width={15} height={15} /> : <EyeIcon width={15} height={15} />}
    </button>
  );

  return (
    <section className="login">
      <form className="login__form" onSubmit={handleSubmit} noValidate>
        <Link to="/connexion" className="pw__back">
          <ArrowLeftIcon width={13} height={13} />
          Retour à la connexion
        </Link>

        <h2 className="login__title">Nouveau mot de passe</h2>
        <p className="login__lead">Choisissez un nouveau mot de passe pour votre compte StudyConnect.</p>

        {linkInvalid ? (
          <div className="pw__danger" role="alert">
            <div>
              <strong>Lien invalide ou expiré</strong>
              <p>
                Ce lien a déjà été utilisé ou n’est plus valable (30 minutes).{" "}
                <Link to="/mot-de-passe-oublie">Demander un nouveau lien</Link>
              </p>
            </div>
          </div>
        ) : (
          <>
            <div className="login__fields">
              <div>
                <InputField
                  ref={passwordRef}
                  label="Nouveau mot de passe"
                  type={show ? "text" : "password"}
                  name="password"
                  autoComplete="new-password"
                  placeholder="Choisissez un mot de passe"
                  icon={<LockIcon width={14} height={14} />}
                  value={password}
                  onChange={(e) => setPassword(e.target.value)}
                  status={passwordError ? "invalid" : undefined}
                  hint={passwordError}
                  trailing={eye}
                  autoFocus
                  required
                />
                <PasswordStrength password={password} />
              </div>

              <InputField
                label="Confirmer le mot de passe"
                type={show ? "text" : "password"}
                name="confirm"
                autoComplete="new-password"
                placeholder="Retapez le mot de passe"
                icon={<LockIcon width={14} height={14} />}
                value={confirm}
                onChange={(e) => setConfirm(e.target.value)}
                status={confirmError ? "invalid" : confirm && confirm === password ? "valid" : undefined}
                hint={confirmError || (confirm && confirm === password ? "Les mots de passe correspondent" : "")}
                required
              />
            </div>

            {error && (
              <div className="alert alert-danger login__alert mt-3 mb-0" role="alert">
                {error}
              </div>
            )}

            <button type="submit" className="login__submit pw__submit" disabled={loading}>
              {loading && <span className="spinner-border spinner-border-sm me-2" aria-hidden="true" />}
              {loading ? "Enregistrement…" : "Enregistrer le mot de passe"}
            </button>
          </>
        )}
      </form>
    </section>
  );
}
