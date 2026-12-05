export type Locale = "en" | "bn";

export function localeFromCookie(value: string | undefined): Locale {
  return value === "bn" ? "bn" : "en";
}
