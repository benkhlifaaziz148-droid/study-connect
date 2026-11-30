import { useEffect, useId, useState } from "react";
import { createEvenement, updateEvenement } from "../../api/evenements.js";
import { parseApiError } from "../../api/client.js";
import { useCurrentUser } from "../../context/currentUser.js";
import { EVENT_TYPES, fromLocalInput, toLocalInput } from "../../utils/evenements.js";
import "../InputField.css";
import "../ressources/ShareRessourceModal.css";
import "./EventFormModal.css";

/** Tomorrow 14:00 → 16:00 (local time), as datetime-local values. */
function defaultDates() {
  const start = new Date();
  start.setDate(start.getDate() + 1);
  start.setHours(14, 0, 0, 0);
  const end = new Date(start.getTime() + 2 * 3600 * 1000);
  return [toLocalInput(start.toISOString()), toLocalInput(end.toISOString())];
}

/**
 * "Créer un événement" / "Modifier l'événement" (Bootstrap 5 modal).
 * evenement = null → creation (group or public event), otherwise edition (the group can't change).
 */
export default function EventFormModal({ evenement = null, defaultGroupId = "", defaultDay = null, onClose, onSaved }) {
  const { myGroups } = useCurrentUser();
  const ids = { titre: useId(), type: useId(), groupe: useId(), debut: useId(), fin: useId(), lieu: useId(), visio: useId(), cap: useId(), desc: useId() };
  const editing = evenement !== null;

  const [initialStart, initialEnd] = (() => {
    if (editing) return [toLocalInput(evenement.debut), toLocalInput(evenement.fin)];
    const [s, e] = defaultDates();
    if (!defaultDay) return [s, e];
    return [`${defaultDay}T${s.slice(11)}`, `${defaultDay}T${e.slice(11)}`];
  })();

  const [form, setForm] = useState({
    titre: evenement?.titre ?? "",
    type: evenement?.type ?? "REVISION",
    groupeId: editing ? String(evenement.groupe?.id ?? "") : String(defaultGroupId ?? ""),
    debut: initialStart,
    fin: initialEnd,
    lieu: evenement?.lieu ?? "",
    lienVisio: evenement?.lienVisio ?? "",
    capacite: evenement?.capacite ? String(evenement.capacite) : "",
    description: evenement?.description ?? "",
  });
  const [errors, setErrors] = useState({});
  const [formError, setFormError] = useState("");
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    const onKey = (e) => e.key === "Escape" && !busy && onClose();
    document.addEventListener("keydown", onKey);
    document.body.classList.add("modal-open");
    return () => {
      document.removeEventListener("keydown", onKey);
      document.body.classList.remove("modal-open");
    };
  }, [busy, onClose]);

  const set = (field) => (e) => setForm((f) => ({ ...f, [field]: e.target.value }));

  // Moving the start keeps the same duration.
  const setDebut = (e) => {
    const value = e.target.value;
    setForm((f) => {
      const duration = new Date(f.fin) - new Date(f.debut);
      const next = { ...f, debut: value };
      if (value && duration > 0) next.fin = toLocalInput(new Date(new Date(value).getTime() + duration).toISOString());
      return next;
    });
  };

  const validate = () => {
    const e = {};
    if (form.titre.trim().length < 3) e.titre = "Le titre doit contenir au moins 3 caractères.";
    if (!form.debut) e.debut = "La date de début est obligatoire.";
    else if (!editing && new Date(form.debut) < new Date()) e.debut = "La date de début est déjà passée.";
    if (!form.fin) e.fin = "La date de fin est obligatoire.";
    else if (form.debut && new Date(form.fin) <= new Date(form.debut)) e.fin = "La fin doit être après le début.";
    if (form.lienVisio && !/^https?:\/\/\S+\.\S{2,}/i.test(form.lienVisio.trim())) e.lienVisio = "Entrez une adresse complète, par exemple https://meet.google.com/abc-defg-hij";
    if (form.capacite && (Number(form.capacite) < 2 || Number(form.capacite) > 500)) e.capacite = "Entre 2 et 500 personnes.";
    return e;
  };

  const submit = async (ev) => {
    ev.preventDefault();
    const e = validate();
    setErrors(e);
    setFormError("");
    if (Object.keys(e).length) return;

    const payload = {
      titre: form.titre.trim(),
      type: form.type,
      debut: fromLocalInput(form.debut),
      fin: fromLocalInput(form.fin),
      lieu: form.lieu.trim(),
      lienVisio: form.lienVisio.trim(),
      capacite: form.capacite ? Number(form.capacite) : null,
      description: form.description.trim(),
      groupeId: form.groupeId ? Number(form.groupeId) : null,
    };

    setBusy(true);
    try {
      const saved = editing ? await updateEvenement(evenement.id, payload) : await createEvenement(payload);
      onSaved(saved);
    } catch (err) {
      const { fields, message } = parseApiError(err);
      setErrors(fields);
      setFormError(Object.keys(fields).length ? "Corrigez les champs en rouge." : message);
      setBusy(false);
    }
  };

  const field = (name) => `field ${errors[name] ? "field--invalid" : ""}`;
  const hint = (name) => errors[name] && <p className="field__hint">{errors[name]}</p>;

  return (
    <>
      <div className="modal d-block share-modal" role="dialog" aria-modal="true" aria-labelledby="event-form-title">
        <div className="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
          <div className="modal-content">
            <div className="modal-header">
              <h5 className="modal-title" id="event-form-title">
                {editing ? "Modifier l’événement" : "Créer un événement"}
              </h5>
              <button type="button" className="btn-close" aria-label="Fermer" onClick={onClose} disabled={busy} />
            </div>
            <form onSubmit={submit} noValidate className="d-contents">
              <div className="modal-body share evform">
                <div className="evform__types" role="radiogroup" aria-label="Type d’événement">
                  {EVENT_TYPES.map((t) => (
                    <button
                      key={t.value}
                      type="button"
                      role="radio"
                      aria-checked={form.type === t.value}
                      className={`evform__type ${form.type === t.value ? "is-active" : ""}`}
                      style={{ "--c": t.color, "--bg": t.bg }}
                      onClick={() => setForm((f) => ({ ...f, type: t.value }))}
                      disabled={busy}
                    >
                      {t.label}
                    </button>
                  ))}
                </div>

                <div className={field("titre")}>
                  <label className="field__label" htmlFor={ids.titre}>
                    Titre
                  </label>
                  <div className="field__control">
                    <input id={ids.titre} className="field__input" maxLength={160} placeholder="Ex. Révision Doctrine avant l’examen" value={form.titre} onChange={set("titre")} disabled={busy} />
                  </div>
                  {hint("titre")}
                </div>

                <div className={field("groupeId")}>
                  <label className="field__label" htmlFor={ids.groupe}>
                    Visible par
                  </label>
                  <select id={ids.groupe} className="form-select share__select" value={form.groupeId} onChange={set("groupeId")} disabled={busy || editing}>
                    <option value="">Tous les étudiants (événement public)</option>
                    {myGroups.map((g) => (
                      <option key={g.id} value={g.id}>
                        Membres du groupe « {g.nom} »
                      </option>
                    ))}
                    {editing && evenement.groupe && !myGroups.some((g) => g.id === evenement.groupe.id) && <option value={evenement.groupe.id}>{evenement.groupe.nom}</option>}
                  </select>
                  {hint("groupeId")}
                </div>

                <div className="evform__row">
                  <div className={field("debut")}>
                    <label className="field__label" htmlFor={ids.debut}>
                      Début
                    </label>
                    <div className="field__control">
                      <input id={ids.debut} type="datetime-local" className="field__input" value={form.debut} onChange={setDebut} disabled={busy} />
                    </div>
                    {hint("debut")}
                  </div>
                  <div className={field("fin")}>
                    <label className="field__label" htmlFor={ids.fin}>
                      Fin
                    </label>
                    <div className="field__control">
                      <input id={ids.fin} type="datetime-local" className="field__input" value={form.fin} min={form.debut} onChange={set("fin")} disabled={busy} />
                    </div>
                    {hint("fin")}
                  </div>
                </div>

                <div className="evform__row">
                  <div className={field("lieu")}>
                    <label className="field__label" htmlFor={ids.lieu}>
                      Lieu <span className="share__optional">(optionnel)</span>
                    </label>
                    <div className="field__control">
                      <input id={ids.lieu} className="field__input" maxLength={150} placeholder="Ex. Salle B12, bibliothèque" value={form.lieu} onChange={set("lieu")} disabled={busy} />
                    </div>
                    {hint("lieu")}
                  </div>
                  <div className={field("lienVisio")}>
                    <label className="field__label" htmlFor={ids.visio}>
                      Lien de visio <span className="share__optional">(optionnel)</span>
                    </label>
                    <div className="field__control">
                      <input id={ids.visio} type="url" inputMode="url" className="field__input" placeholder="https://meet.google.com/…" value={form.lienVisio} onChange={set("lienVisio")} disabled={busy} />
                    </div>
                    {hint("lienVisio")}
                  </div>
                </div>

                <div className={`${field("capacite")} evform__cap`}>
                  <label className="field__label" htmlFor={ids.cap}>
                    Nombre de places <span className="share__optional">(vide = illimité)</span>
                  </label>
                  <div className="field__control">
                    <input id={ids.cap} type="number" min={2} max={500} className="field__input" placeholder="Illimité" value={form.capacite} onChange={set("capacite")} disabled={busy} />
                  </div>
                  {hint("capacite")}
                </div>

                <div className={field("description")}>
                  <label className="field__label" htmlFor={ids.desc}>
                    Description <span className="share__optional">(optionnel)</span>
                  </label>
                  <textarea id={ids.desc} className="share__textarea" rows={3} maxLength={2000} placeholder="Programme, ce qu’il faut apporter…" value={form.description} onChange={set("description")} disabled={busy} />
                  {hint("description")}
                </div>

                {formError && <div className="alert alert-danger py-2 mb-0">{formError}</div>}
              </div>
              <div className="modal-footer">
                <button type="button" className="btn btn-light" onClick={onClose} disabled={busy}>
                  Annuler
                </button>
                <button type="submit" className="btn share__submit" disabled={busy}>
                  {busy && <span className="spinner-border spinner-border-sm me-2" aria-hidden="true" />}
                  {editing ? "Enregistrer" : "Créer l’événement"}
                </button>
              </div>
            </form>
          </div>
        </div>
      </div>
      <div className="modal-backdrop show" />
    </>
  );
}
