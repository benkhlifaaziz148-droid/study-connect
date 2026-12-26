import { useEffect, useId, useState } from "react";
import ConfirmModal from "../../components/ConfirmModal.jsx";
import { adminApi } from "../../api/admin.js";
import { parseApiError } from "../../api/client.js";

const MAX = 240;
const PAGES = [
  ["/accueil", "Tableau de bord"],
  ["/evenements", "Événements"],
  ["/groupes", "Groupes"],
  ["/ressources", "Ressources"],
  ["/messages", "Messages"],
  ["/profil", "Mon profil"],
];

/** /admin/annonces — a notification for every active student (can't be turned off in the preferences). */
export default function AdminAnnouncePage() {
  const ids = { texte: useId(), lien: useId() };
  const [texte, setTexte] = useState("");
  const [lien, setLien] = useState("/accueil");
  const [error, setError] = useState("");
  const [result, setResult] = useState("");
  const [confirming, setConfirming] = useState(false);
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    document.title = "StudyConnect – Administration · Annonce";
  }, []);

  const valid = texte.trim().length >= 5 && texte.trim().length <= MAX;

  const send = async () => {
    setBusy(true);
    setError("");
    try {
      const { envoyees } = await adminApi.announce(texte.trim(), lien);
      setResult(`Annonce envoyée à ${envoyees} étudiant${envoyees > 1 ? "s" : ""}.`);
      setTexte("");
    } catch (err) {
      const { fields, message } = parseApiError(err);
      setError(Object.values(fields)[0] ?? message);
    } finally {
      setBusy(false);
      setConfirming(false);
    }
  };

  return (
    <section className="adm-card adm-announce">
      <h2>Envoyer une annonce</h2>
      <p className="adm-muted">Tous les comptes actifs la reçoivent en notification (en direct pour ceux qui sont connectés). Les étudiants ne peuvent pas désactiver les annonces : réservez-les aux informations importantes.</p>

      <form
        onSubmit={(e) => {
          e.preventDefault();
          if (valid) setConfirming(true);
        }}
      >
        <label className="field__label" htmlFor={ids.texte}>
          Message
        </label>
        <textarea id={ids.texte} className="share__textarea" rows={3} maxLength={MAX} value={texte} onChange={(e) => setTexte(e.target.value)} placeholder="Ex. Journée portes ouvertes du département TI samedi à 9h : inscrivez-vous dans Événements !" />
        <small className={`adm-counter ${texte.length > MAX - 20 ? "is-warn" : ""}`}>
          {texte.length}/{MAX}
        </small>

        <label className="field__label" htmlFor={ids.lien}>
          Page ouverte au clic
        </label>
        <select id={ids.lien} className="form-select share__select" value={lien} onChange={(e) => setLien(e.target.value)}>
          {PAGES.map(([value, label]) => (
            <option key={value} value={value}>
              {label} ({value})
            </option>
          ))}
        </select>

        {texte.trim() && (
          <div className="adm-preview" aria-label="Aperçu">
            <small>Aperçu de la notification</small>
            <p>Annonce : {texte.trim()}</p>
          </div>
        )}

        {error && <div className="alert alert-danger py-2 mt-3 mb-0">{error}</div>}
        {result && <div className="alert alert-success py-2 mt-3 mb-0">{result}</div>}

        <button type="submit" className="btn share__submit adm-send" disabled={!valid || busy}>
          Envoyer à tous les étudiants
        </button>
      </form>

      {confirming && (
        <ConfirmModal title="Envoyer cette annonce ?" confirmLabel="Envoyer" busy={busy} onConfirm={send} onCancel={() => setConfirming(false)}>
          « {texte.trim()} » sera envoyée à tous les comptes actifs. Elle ne pourra pas être retirée une fois envoyée.
        </ConfirmModal>
      )}
    </section>
  );
}
