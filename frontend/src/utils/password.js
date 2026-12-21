// The same rules the API enforces (Password::defaults() in
// AppServiceProvider): keep the two in step.
export const PASSWORD_RULES = [
  { key: 'length', test: (pw) => pw.length >= 8 },
  { key: 'upper', test: (pw) => /\p{Lu}/u.test(pw) },
  { key: 'lower', test: (pw) => /\p{Ll}/u.test(pw) },
  { key: 'number', test: (pw) => /\p{N}/u.test(pw) },
  { key: 'symbol', test: (pw) => /[\p{Z}\p{S}\p{P}]/u.test(pw) },
]

export function isStrongPassword(pw) {
  return PASSWORD_RULES.every((rule) => rule.test(pw || ''))
}
