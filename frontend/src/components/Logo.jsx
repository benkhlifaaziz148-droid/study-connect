import "./Logo.css";

export default function Logo() {
  return (
    <div className="logo">
      <span className="logo__mark" aria-hidden="true">
        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="#1c2260" strokeWidth="2.4" strokeLinecap="round">
          <circle cx="7" cy="8" r="2" />
          <circle cx="17" cy="16" r="2" />
          <path d="m8.6 9.2 6.8 5.6" />
        </svg>
      </span>
      <span className="logo__name">StudyConnect</span>
    </div>
  );
}
