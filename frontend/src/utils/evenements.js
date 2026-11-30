/** Display helpers for events (Module 6). Dates come from the API in UTC and are shown in local time. */

export const EVENT_TYPES = [
  { value: "REVISION", label: "Révision", color: "#2b4a9c", bg: "#e8eeff" },
  { value: "ATELIER", label: "Atelier", color: "#1f8a7a", bg: "#e2f5f2" },
  { value: "REUNION", label: "Réunion", color: "#6b5bd6", bg: "#efecff" },
  { value: "SOUTENANCE", label: "Soutenance", color: "#c2661b", bg: "#fdf0e3" },
  { value: "EXAMEN", label: "Examen", color: "#c43d5a", bg: "#fde9ee" },
  { value: "AUTRE", label: "Autre", color: "#5c6490", bg: "#eef0f7" },
];

export const eventType = (value) => EVENT_TYPES.find((t) => t.value === value) ?? EVENT_TYPES[EVENT_TYPES.length - 1];

const capitalize = (s) => s.charAt(0).toUpperCase() + s.slice(1);

/** "14:00" */
export const timeLabel = (iso) => new Date(iso).toLocaleTimeString("fr-FR", { hour: "2-digit", minute: "2-digit" });

/** "Samedi 5 décembre" (+ year if not this year) */
export function dayLabel(date) {
  const d = date instanceof Date ? date : new Date(date);
  const opts = { weekday: "long", day: "numeric", month: "long" };
  if (d.getFullYear() !== new Date().getFullYear()) opts.year = "numeric";
  return capitalize(d.toLocaleDateString("fr-FR", opts));
}

/** "Sam. 5 déc., 14:00 – 16:00"  or  "5 déc. 14:00 → 7 déc. 18:00" when it spans several days */
export function rangeLabel(debut, fin) {
  const a = new Date(debut);
  const b = new Date(fin);
  const short = (d) => d.toLocaleDateString("fr-FR", { weekday: "short", day: "numeric", month: "short" });
  if (sameDay(a, b)) return `${capitalize(short(a))}, ${timeLabel(debut)} – ${timeLabel(fin)}`;
  return `${capitalize(short(a))} ${timeLabel(debut)} → ${short(b)} ${timeLabel(fin)}`;
}

export const sameDay = (a, b) => a.getFullYear() === b.getFullYear() && a.getMonth() === b.getMonth() && a.getDate() === b.getDate();

/** "2026-12-05" in LOCAL time (calendar keys, API "du"/"au"). */
export const ymd = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, "0")}-${String(d.getDate()).padStart(2, "0")}`;

/** ISO (UTC) → value of an <input type="datetime-local"> in local time: "2026-12-05T14:00". */
export function toLocalInput(iso) {
  if (!iso) return "";
  const d = new Date(iso);
  return `${ymd(d)}T${String(d.getHours()).padStart(2, "0")}:${String(d.getMinutes()).padStart(2, "0")}`;
}

/** <input type="datetime-local"> value (local time) → ISO with time zone, as the API requires. */
export const fromLocalInput = (value) => (value ? new Date(value).toISOString() : "");

/**
 * Weeks of a month view (Monday first), 6 weeks max: [[Date × 7], …].
 * Also returns the period to ask the API for (first and day after last shown day).
 */
export function monthGrid(year, month) {
  const first = new Date(year, month, 1);
  const start = new Date(year, month, 1 - ((first.getDay() + 6) % 7));
  const weeks = [];
  const cursor = new Date(start);
  do {
    const week = [];
    for (let i = 0; i < 7; i += 1) {
      week.push(new Date(cursor));
      cursor.setDate(cursor.getDate() + 1);
    }
    weeks.push(week);
  } while (cursor.getMonth() === month);
  return { weeks, du: ymd(start), au: ymd(cursor) };
}

/** Does the event happen (at least partly) on this local day? */
export function happensOn(evenement, day) {
  const startOfDay = new Date(day.getFullYear(), day.getMonth(), day.getDate());
  const endOfDay = new Date(day.getFullYear(), day.getMonth(), day.getDate() + 1);
  return new Date(evenement.debut) < endOfDay && new Date(evenement.fin) > startOfDay;
}

/** Message after "Je participe" depending on the Google Agenda result. */
export function syncMessage(synchronisation) {
  if (synchronisation === "ajoute") return "Ajouté à votre Google Agenda.";
  if (synchronisation === "erreur") return "Inscription enregistrée, mais Google Agenda n’a pas répondu. Réessayez depuis la page de l’événement.";
  return "";
}
