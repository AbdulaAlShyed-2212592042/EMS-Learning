"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { LocaleProvider, useLocale, type Locale } from "../lib/i18n";

function Navigation() {
  const { locale, setLocale, t } = useLocale();
  const pathname = usePathname();
  const links = [
    { href: "/", label: t("Dashboard") },
    { href: "/students", label: t("Student management") },
    { href: "/academic-records", label: t("Academic records") },
    { href: "/employees", label: t("Teacher and employee management") },
    { href: "/attendance", label: t("Attendance management") },
    { href: "/notices", label: t("Notice board") },
    { href: "/classroom", label: t("Classroom routines and homework") },
    { href: "/examinations", label: t("Examinations and results") },
    { href: "/roles", label: t("Roles and permissions") },
    { href: "/finance", label: t("Fees and payments") },
  ];

  return (
    <header className="app-shell-header">
      <Link aria-label={t("Education Management System")} className="app-shell-brand" href="/">
        <span className="app-shell-brand-mark" aria-hidden="true">EM</span>
        <span className="app-shell-brand-copy">
          <strong>EMS</strong>
          <small>{t("Education Management System")}</small>
        </span>
      </Link>
      <nav aria-label={t("Application navigation")} className="app-shell-nav">
        {links.map((link) => {
          const active = pathname === link.href || (link.href !== "/" && pathname.startsWith(link.href));
          return (
            <Link className={active ? "app-shell-nav-link active" : "app-shell-nav-link"} href={link.href} key={link.href}>
              {link.label}
            </Link>
          );
        })}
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
