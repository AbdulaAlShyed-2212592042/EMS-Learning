import type { Metadata } from "next";
import "./styles.css";

export const metadata: Metadata = {
  title: "EMS | Management",
  description: "Education Management System student, teacher and employee management.",
};

export default function RootLayout({
  children,
}: Readonly<{
  children: React.ReactNode;
}>) {
  return (
    <html lang="en">
      <body>{children}</body>
    </html>
  );
}
