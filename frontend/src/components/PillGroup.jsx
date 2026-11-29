import { useId } from "react";
import "./PillGroup.css";

/**
 * Single choice shown as pills (Filière, Année). Built on real radio inputs,
 * so it works with the keyboard (arrow keys) and screen readers.
 */
export default function PillGroup({ label, name, options, value, onChange, error }) {
  const id = useId();
  return (
    <fieldset className={`pills ${error ? "pills--invalid" : ""}`} aria-describedby={error ? `${id}-err` : undefined}>
      <legend className="pills__label">{label}</legend>
      <div className="pills__list">
        {options.map((opt) => (
          <label key={opt.value} className={`pills__item ${value === opt.value ? "is-active" : ""}`}>
            <input
              type="radio"
              name={name}
              value={opt.value}
              checked={value === opt.value}
              onChange={() => onChange(opt.value)}
            />
            {opt.label}
          </label>
        ))}
      </div>
      {error && (
        <p id={`${id}-err`} className="pills__error">
          {error}
        </p>
      )}
    </fieldset>
  );
}
