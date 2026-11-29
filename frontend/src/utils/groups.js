/** Same rules as the backend (backend/src/Dto/GroupRequest.php, backend/src/Entity/Group.php). */
export const GROUP_RULES = {
  nomMin: 3,
  nomMax: 100,
  descriptionMax: 1000,
  quotaMin: 2,
  quotaMax: 20,
};

export const GROUP_TAG_RULES = {
  max: 8,
  maxLength: 20,
  pattern: /^[\p{L}\p{N}.+#/&-]+$/u,
  patternMessage: "Un tag : lettres, chiffres et . + # / & - (sans espace).",
  noun: "tag",
};
