import { useId } from "react";
import "./InputField.css";

/**
 * Labelled input. Optional:
 *  - icon / trailing: elements before / after the input
 *  - status: "valid" | "invalid" (border color)
 *  - hint: helper or error text shown under the field
 */
export default function InputField({ label, icon, trailing, status, hint, ...inputProps }) {
  const id = useId();
  const hintId = hint ? `${id}-hint` : undefined;
  return (
    <div className={`field ${status ? `field--${status}` : ""}`}>
      <label className="field__label" htmlFor={id}>
        {label}
      </label>
      <div className="field__control">
        {icon && <span className="field__icon">{icon}</span>}
        <input
          id={id}
          className="field__input"
          aria-invalid={status === "invalid" || undefined}
          aria-describedby={hintId}
          {...inputProps}
        />
        {trailing}
      </div>
      {hint && (
        <p id={hintId} className="field__hint">
          {hint}
        </p>
      )}
    </div>
  );
}
