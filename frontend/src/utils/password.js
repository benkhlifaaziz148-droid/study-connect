/** Same rules as the backend (backend/src/Dto/RegisterRequest.php). */
export const PASSWORD_RULES = [
  { test: (p) => p.length >= 12, label: "12 caractères" },
  { test: (p) => /[A-Z]/.test(p), label: "une majuscule" },
  { test: (p) => /\d/.test(p), label: "un chiffre" },
  { test: (p) => /[^A-Za-z0-9]/.test(p), label: "un symbole" },
];

export const isPasswordStrong = (p) => PASSWORD_RULES.every((r) => r.test(p));
