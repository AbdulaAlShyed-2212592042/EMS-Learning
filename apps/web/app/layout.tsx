import type { Metadata } from "next";
import { cookies } from "next/headers";
import AppShell from "./AppShell";
import { localeFromCookie } from "../lib/locale";
import "./styles.css";

export const metadata: Metadata = {
  title: "EMS | Management",
  description: "Education Management System student, teacher and employee management.",
};

export default async function RootLayout({
  children,
}: Readonly<{
  children: React.ReactNode;
}>) {
  const locale = localeFromCookie((await cookies()).get("ems_locale")?.value);

  return (
    <html lang={locale}>
      <body>
        <AppShell initialLocale={locale}>{children}</AppShell>
      </body>
    </html>
  );
}
