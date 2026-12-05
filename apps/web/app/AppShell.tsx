"use client";

import Link from "next/link";
import { LocaleProvider, useLocale, type Locale } from "../lib/i18n";

function Navigation() {
  const { locale, setLocale, t } = useLocale();

  return (
    <header className="app-shell-header">
      <Link aria-label={t("Education Management System")} className="app-shell-brand" href="/">
        EMS
      </Link>
      <nav aria-label={t("Application navigation")} className="app-shell-nav">
        <Link href="/">{t("Dashboard")}</Link>
        <Link href="/students">{t("Student management")}</Link>
        <Link href="/academic-records">{t("Academic records")}</Link>
        <Link href="/employees">{t("Teacher and employee management")}</Link>
        <Link href="/attendance">{t("Attendance management")}</Link>
        <Link href="/classroom">{t("Classroom routines and homework")}</Link>
        <Link href="/examinations">{t("Examinations and results")}</Link>
        <Link href="/roles">{t("Roles and permissions")}</Link>
        <Link href="/finance">{t("Fees and payments")}</Link>
      </nav>
      <label className="locale-picker">
        <span>{t("Language")}</span>
        <select
          aria-label={t("Language")}
          onChange={(event) => setLocale(event.target.value as Locale)}
          value={locale}
        >
          <option value="en">English</option>
          <option value="bn">বাংলা</option>
        </select>
      </label>
    </header>
  );
}

export default function AppShell({
  initialLocale,
  children,
}: {
  initialLocale: Locale;
  children: React.ReactNode;
}) {
  return (
    <LocaleProvider initialLocale={initialLocale}>
      <Navigation />
      {children}
    </LocaleProvider>
  );
}
