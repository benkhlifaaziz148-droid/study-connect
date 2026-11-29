import { useEffect, useId, useRef, useState } from "react";
import { CloseIcon } from "../Icons.jsx";
import { fetchCompetenceSuggestions } from "../../api/auth.js";
import { TAG_RULES } from "../../utils/competences.js";
import "./TagInput.css";

const clean = (s) => s.trim().replace(/\s+/g, " ");

/** Default suggestions: skills already used by students (GET /api/competences?q=). */
const suggestCompetences = async (q, signal) => (await fetchCompetenceSuggestions(q, { signal })).map((i) => i.nom);

/**
 * Tags input: Enter or comma adds, × or Backspace removes, suggestions while typing.
 * Used for profile skills (default) and group tags (custom rules, "#" prefix).
 *
 * props:
 *  - rules   { max, maxLength, pattern, patternMessage?, noun? }   (default: profile skills)
 *  - suggest async (query, signal) => string[]   (default: skills; null disables suggestions)
 *  - prefix  text shown before each tag (e.g. "#")
 */
export default function TagInput({
  label,
  value,
  onChange,
  error,
  rules = TAG_RULES,
  suggest = suggestCompetences,
  prefix = "",
  placeholder = "Ex. Symfony, React, SQL…",
}) {
  const id = useId();
  const listId = `${id}-list`;
  const inputRef = useRef(null);
  const [text, setText] = useState("");
  const [localError, setLocalError] = useState("");
  const [suggestions, setSuggestions] = useState([]);
  const [highlight, setHighlight] = useState(-1);
  const [focused, setFocused] = useState(false);

  const noun = rules.noun ?? "compétence";
  const full = value.length >= rules.max;
  const normalize = (s) => clean(prefix ? s.replace(new RegExp(`^\\${prefix}+`), "") : s);

  // Suggestions (debounced, previous request cancelled), only while typing.
  const query = normalize(text);
  useEffect(() => {
    if (!suggest || !focused || full || !query) return undefined;
    const controller = new AbortController();
    const timer = setTimeout(() => {
      suggest(query, controller.signal)
        .then((names) => {
          setSuggestions(
            names.filter((n) => rules.pattern.test(n) && !value.some((t) => t.toLowerCase() === n.toLowerCase())),
          );
          setHighlight(-1);
        })
        .catch(() => {});
    }, 200);
    return () => {
      clearTimeout(timer);
      controller.abort();
    };
  }, [query, focused, full, value, suggest, rules]);

  /** Adds one or several tags (several when "a, b, c" is pasted). Invalid ones are skipped with a message. */
  const add = (...raws) => {
    const next = [...value];
    let message = "";
    let blocking = false; // error the user should correct in the input
    for (const raw of raws) {
      const tag = normalize(raw);
      if (!tag) continue;
      if (next.length >= rules.max) message = `Maximum ${rules.max} ${noun}s.`;
      else if (tag.length > rules.maxLength) {
        message = `${rules.maxLength} caractères maximum par ${noun}.`;
        blocking = true;
      } else if (!rules.pattern.test(tag)) {
        message = rules.patternMessage ?? "Lettres, chiffres, espaces et . + # / & - uniquement.";
        blocking = true;
      } else if (next.some((t) => t.toLowerCase() === tag.toLowerCase())) message = `« ${tag} » est déjà dans la liste.`;
      else next.push(tag);
    }
    if (next.length !== value.length) onChange(next);
    // Keep an invalid single entry in the input so it can be corrected; clear it otherwise.
    if (!(raws.length === 1 && blocking)) setText("");
    setLocalError(message);
    setSuggestions([]);
    setHighlight(-1);
  };

  const remove = (tag) => {
    onChange(value.filter((t) => t !== tag));
    setLocalError("");
    inputRef.current?.focus();
  };

  const open = focused && query !== "" && suggestions.length > 0 && !full;

  const onKeyDown = (e) => {
    if (e.key === "ArrowDown" && open) {
      e.preventDefault();
      setHighlight((h) => (h + 1) % suggestions.length);
    } else if (e.key === "ArrowUp" && open) {
      e.preventDefault();
      setHighlight((h) => (h <= 0 ? suggestions.length - 1 : h - 1));
    } else if (e.key === "Enter") {
      e.preventDefault();
      // Enter takes the suggestion only if one was picked with the arrow keys.
      add(highlight >= 0 && open ? suggestions[highlight] : text);
    } else if (e.key === ",") {
      // A comma always adds exactly what was typed.
      e.preventDefault();
      add(text);
    } else if (e.key === "Backspace" && !text && value.length) {
      remove(value[value.length - 1]);
    } else if (e.key === "Escape") {
      setSuggestions([]);
    }
  };

  const shownError = localError || error;

  return (
    <div className={`tags ${shownError ? "tags--invalid" : ""}`}>
      <div className="tags__head">
        <label className="field__label" htmlFor={id}>
          {label}
        </label>
        <span className="tags__count">
          {value.length}/{rules.max}
        </span>
      </div>

      <div className="tags__box" onClick={() => inputRef.current?.focus()}>
        {value.map((tag) => (
          <span key={tag} className="tags__tag">
            {prefix}
            {tag}
            <button type="button" onClick={() => remove(tag)} aria-label={`Retirer ${tag}`}>
              <CloseIcon width={11} height={11} />
            </button>
          </span>
        ))}
        <input
          ref={inputRef}
          id={id}
          className="tags__input"
          value={text}
          placeholder={full ? "Maximum atteint" : value.length ? "Ajouter…" : placeholder}
          disabled={full}
          onChange={(e) => {
            const v = e.target.value;
            setHighlight(-1); // a picked suggestion no longer matches what is typed
            if (localError) setLocalError("");
            if (v.includes(",")) add(...v.split(",")); // pasted "a, b, c"
            else setText(v);
          }}
          onKeyDown={onKeyDown}
          onFocus={() => setFocused(true)}
          onBlur={() => {
            setFocused(false);
            if (text.trim()) add(text);
          }}
          role="combobox"
          aria-expanded={open}
          aria-controls={listId}
          aria-autocomplete="list"
          aria-activedescendant={highlight >= 0 ? `${listId}-${highlight}` : undefined}
          maxLength={rules.maxLength + 5}
        />
      </div>

      {open && (
        <ul id={listId} className="tags__suggestions" role="listbox">
          {suggestions.map((s, i) => (
            <li
              key={s}
              id={`${listId}-${i}`}
              role="option"
              aria-selected={i === highlight}
              className={i === highlight ? "is-active" : ""}
              onMouseDown={(e) => {
                e.preventDefault(); // keep focus in the input
                add(s);
              }}
            >
              {prefix}
              {s}
            </li>
          ))}
        </ul>
      )}

      <p className={`tags__hint ${shownError ? "is-error" : ""}`}>
        {shownError || `Appuyez sur Entrée ou tapez une virgule pour ajouter une ${noun}.`}
      </p>
    </div>
  );
}
