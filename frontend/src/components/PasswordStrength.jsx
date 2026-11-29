import { PASSWORD_RULES } from "../utils/password.js";
import "./PasswordStrength.css";

const LEVELS = [
  { label: "", tone: "" },
  { label: "Faible", tone: "weak" },
  { label: "Moyen", tone: "medium" },
  { label: "Bon", tone: "good" },
  { label: "Robuste", tone: "strong" },
];

export default function PasswordStrength({ password }) {
  const score = PASSWORD_RULES.filter((r) => r.test(password)).length;
  const level = password ? LEVELS[score] ?? LEVELS[1] : LEVELS[0];
  const missing = PASSWORD_RULES.filter((r) => !r.test(password)).map((r) => r.label);

  return (
    <div className={`strength strength--${level.tone || "empty"}`}>
      <div className="strength__bar">
        <div className="strength__segments" aria-hidden="true">
          {PASSWORD_RULES.map((_, i) => (
            <span key={i} className={password && i < Math.max(score, 1) ? "is-on" : ""} />
          ))}
        </div>
        <span className="strength__label" aria-live="polite">
          {level.label}
        </span>
      </div>
      <p className="strength__hint">
        {password && missing.length > 0
          ? `Il manque : ${missing.join(", ")}.`
          : "12 caractères minimum, avec une majuscule, un chiffre et un symbole."}
      </p>
    </div>
  );
}
