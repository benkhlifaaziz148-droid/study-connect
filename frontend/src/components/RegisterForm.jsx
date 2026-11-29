import { useState } from "react";
import { Link, useNavigate } from "react-router-dom";
import InputField from "./InputField.jsx";
import PillGroup from "./PillGroup.jsx";
import PasswordStrength from "./PasswordStrength.jsx";
import { isPasswordStrong } from "../utils/password.js";
import PhotoPicker from "./PhotoPicker.jsx";
import { MailIcon, LockIcon, EyeIcon, EyeOffIcon, CheckIcon } from "./Icons.jsx";
import { register } from "../api/auth.js";
import { parseApiError } from "../api/client.js";
import "./LoginForm.css";
import "./RegisterForm.css";

// Values must match the backend enums (src/Enum/Filiere.php, src/Enum/Annee.php).
const FILIERES = [
  { value: "DSI", label: "DSI" },
  { value: "SEM", label: "SEM" },
  { value: "RESEAU", label: "Réseau" },
  { value: "MPDAM", label: "MPDAM" },
  { value: "BI", label: "BI" },
  { value: "IDERIA", label: "IDERIA" },
];
const ANNEES = ["L1", "L2", "L3", "M1", "M2"].map((a) => ({ value: a, label: a }));

const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;
const UNIVERSITY_DOMAIN = "@isetr.tn";

const EMPTY = { prenom: "", nom: "", email: "", password: "", filiere: "", annee: "" };

function validate(v, photo, acceptedCharter) {
  const e = {};
  if (!photo) e.photo = "La photo de profil est obligatoire.";
  if (!v.prenom.trim()) e.prenom = "Le prénom est obligatoire.";
  if (!v.nom.trim()) e.nom = "Le nom est obligatoire.";
  if (!EMAIL_RE.test(v.email.trim())) e.email = "L’adresse email n’est pas valide.";
  if (!isPasswordStrong(v.password)) e.password = "Le mot de passe n’est pas assez robuste.";
  if (!v.filiere) e.filiere = "Choisissez votre filière.";
  if (!v.annee) e.annee = "Choisissez votre année d’étude.";
  if (!acceptedCharter) e.charter = "Vous devez accepter la charte d’utilisation.";
  return e;
}

export default function RegisterForm() {
  const navigate = useNavigate();
  const [values, setValues] = useState(EMPTY);
  const [photo, setPhoto] = useState(null);
  const [acceptedCharter, setAcceptedCharter] = useState(false);
  const [showPassword, setShowPassword] = useState(false);
  const [touched, setTouched] = useState({});
  const [submitted, setSubmitted] = useState(false);
  const [serverErrors, setServerErrors] = useState({});
  const [formError, setFormError] = useState("");
  const [loading, setLoading] = useState(false);

  const clientErrors = validate(values, photo, acceptedCharter);
  // Show a field's error once it was left (blur) or after a submit attempt; server errors always.
  const errorFor = (name) => serverErrors[name] || ((touched[name] || submitted) && clientErrors[name]) || "";

  const set = (name) => (eOrValue) => {
    const value = eOrValue?.target ? eOrValue.target.value : eOrValue;
    setValues((v) => ({ ...v, [name]: value }));
    setServerErrors((s) => ({ ...s, [name]: undefined }));
  };
  const blur = (name) => () => setTouched((t) => ({ ...t, [name]: true }));

  // Email field: green + check when valid, with a special message for university addresses.
  const email = values.email.trim().toLowerCase();
  const emailValid = EMAIL_RE.test(email) && !serverErrors.email;
  const emailError = errorFor("email");
  const emailStatus = emailError ? "invalid" : emailValid ? "valid" : undefined;
  const emailHint =
    emailError ||
    (emailValid
      ? email.endsWith(UNIVERSITY_DOMAIN)
        ? "Adresse universitaire valide"
        : `Adresse valide (une adresse ${UNIVERSITY_DOMAIN} est recommandée)`
      : "");

  const handleSubmit = async (e) => {
    e.preventDefault();
    setSubmitted(true);
    setFormError("");
    if (Object.keys(clientErrors).length > 0) return;

    setLoading(true);
    try {
      // One request: the account is only created if the photo is valid too.
      await register(
        {
          prenom: values.prenom.trim(),
          nom: values.nom.trim(),
          email,
          password: values.password,
          filiere: values.filiere,
          annee: values.annee,
        },
        photo,
      );

      navigate("/connexion", { replace: true, state: { registered: true, email } });
    } catch (err) {
      const { message, fields } = parseApiError(err);
      setServerErrors(fields);
      setFormError(Object.keys(fields).length > 0 ? "Corrigez les champs en rouge." : message);
      setLoading(false);
    }
  };

  return (
    <section className="login register">
      <form className="login__form register__form" onSubmit={handleSubmit} noValidate>
        <h2 className="login__title">Créer un compte</h2>
        <p className="login__lead">Réservé aux étudiants du département TI de l’ISET Rades.</p>

        <div className="login__fields">
          <PhotoPicker
            value={photo}
            onChange={(file) => {
              setPhoto(file);
              setServerErrors((s) => ({ ...s, photo: undefined }));
            }}
            error={serverErrors.photo || (submitted ? clientErrors.photo : "")}
          />

          <div className="register__row">
            <InputField
              label="Prénom"
              name="prenom"
              autoComplete="given-name"
              placeholder="Yasmine"
              value={values.prenom}
              onChange={set("prenom")}
              onBlur={blur("prenom")}
              status={errorFor("prenom") ? "invalid" : undefined}
              hint={errorFor("prenom")}
              required
            />
            <InputField
              label="Nom"
              name="nom"
              autoComplete="family-name"
              placeholder="Ben Salah"
              value={values.nom}
              onChange={set("nom")}
              onBlur={blur("nom")}
              status={errorFor("nom") ? "invalid" : undefined}
              hint={errorFor("nom")}
              required
            />
          </div>

          <InputField
            label="Adresse email"
            type="email"
            name="email"
            autoComplete="email"
            placeholder="prenom.nom@isetr.tn"
            icon={<MailIcon width={14} height={14} />}
            value={values.email}
            onChange={set("email")}
            onBlur={blur("email")}
            status={emailStatus}
            hint={emailHint}
            trailing={
              emailStatus === "valid" ? (
                <span className="field__status">
                  <CheckIcon width={14} height={14} />
                </span>
              ) : null
            }
            required
          />

          <div>
            <InputField
              label="Mot de passe"
              type={showPassword ? "text" : "password"}
              name="password"
              autoComplete="new-password"
              placeholder="Choisissez un mot de passe"
              icon={<LockIcon width={14} height={14} />}
              value={values.password}
              onChange={set("password")}
              onBlur={blur("password")}
              status={errorFor("password") ? "invalid" : undefined}
              // The strength meter below lists missing rules; only show a hint here if empty or rejected by the server.
              hint={serverErrors.password || (errorFor("password") && !values.password ? "Le mot de passe est obligatoire." : "")}
              required
              trailing={
                <button
                  type="button"
                  className="login__eye"
                  onClick={() => setShowPassword((v) => !v)}
                  aria-label={showPassword ? "Masquer le mot de passe" : "Afficher le mot de passe"}
                >
                  {showPassword ? <EyeOffIcon width={15} height={15} /> : <EyeIcon width={15} height={15} />}
                </button>
              }
            />
            <PasswordStrength password={values.password} />
          </div>

          <PillGroup
            label="Filière"
            name="filiere"
            options={FILIERES}
            value={values.filiere}
            onChange={set("filiere")}
            error={errorFor("filiere")}
          />

          <PillGroup
            label="Année d’étude"
            name="annee"
            options={ANNEES}
            value={values.annee}
            onChange={set("annee")}
            error={errorFor("annee")}
          />
        </div>

        <label className={`register__charter ${submitted && clientErrors.charter ? "is-invalid" : ""}`}>
          <input
            type="checkbox"
            checked={acceptedCharter}
            onChange={(e) => setAcceptedCharter(e.target.checked)}
          />
          J’accepte la charte d’utilisation de StudyConnect
        </label>
        {submitted && clientErrors.charter && <p className="register__error">{clientErrors.charter}</p>}

        {formError && (
          <div className="alert alert-danger register__alert" role="alert">
            {formError}
          </div>
        )}

        <button type="submit" className="login__submit register__submit" disabled={loading}>
          {loading && <span className="spinner-border spinner-border-sm me-2" aria-hidden="true" />}
          {loading ? "Création du compte…" : "Créer mon compte"}
        </button>

        <p className="login__signup">
          Déjà inscrit ?{" "}
          <Link to="/connexion" className="login__link">
            Se connecter
          </Link>
        </p>
      </form>
    </section>
  );
}
