"use client";

import { FormEvent, useEffect, useMemo, useState } from "react";
import { useLocale } from "../../lib/i18n";

interface Membership { status: string; institution: { id: string; name: string; status: string }; roles: string[] }
interface CurrentUser { memberships: Membership[] }
interface Envelope<T> { data: T }
interface Branch { id: string; name: string; code: string | null; address: string | null; phone: string | null; email: string | null; status: string }
interface Holiday { id: string; title: string; title_bn: string | null; starts_on: string; ends_on: string; category: string; status: string }
interface AcademicYear { id: string; name: string }

async function requestJson<T>(path: string, options: RequestInit = {}, institutionId = ""): Promise<T> {
  const response = await fetch(`/api/ems/${path}`, {
    ...options,
    headers: {
      Accept: "application/json",
      "Content-Type": "application/json",
      ...(institutionId ? { "X-Institution-ID": institutionId } : {}),
      ...(options.headers ?? {}),
    },
  });
  const payload = await response.json().catch(() => ({}));
  if (!response.ok) throw new Error((payload as { message?: string }).message ?? `Request failed (${response.status}).`);
  return payload as T;
}

export default function AcademicCalendarWorkspace() {
  const { t, translateMessage, formatDate } = useLocale();
  const [user, setUser] = useState<CurrentUser | null>(null);
  const [institutionId, setInstitutionId] = useState("");
  const [branches, setBranches] = useState<Branch[]>([]);
  const [holidays, setHolidays] = useState<Holiday[]>([]);
  const [academicYears, setAcademicYears] = useState<AcademicYear[]>([]);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");
  const [busy, setBusy] = useState(false);

  const memberships = useMemo(
    () => (user?.memberships ?? []).filter((item) => item.status === "active" && item.institution.status === "active"),
    [user],
  );
  const roles = memberships.find((item) => item.institution.id === institutionId)?.roles ?? [];
  const canManage = roles.includes("institution_admin");

  useEffect(() => {
    void (async () => {
      try {
        const me = await requestJson<Envelope<CurrentUser>>("auth/me");
        setUser(me.data);
        const saved = window.localStorage.getItem("ems:selected-institution");
        const chosen = me.data.memberships.find((item) => item.institution.id === saved)
          ?? me.data.memberships.find((item) => item.status === "active" && item.institution.status === "active");
        if (chosen) setInstitutionId(chosen.institution.id);
      } catch (requestError) {
        setError(requestError instanceof Error ? requestError.message : "Account could not be loaded.");
      }
    })();
  }, []);

  async function load() {
    if (!institutionId) return;
    setBusy(true);
    setError("");
    try {
      const [calendar, years] = await Promise.all([
        requestJson<{ data: { branches: Branch[]; holidays: Holiday[] } }>("institution/branches-calendar", {}, institutionId),
        requestJson<{ data: { academic_years: { id: string; name: string }[] } }>("academic-structure", {}, institutionId),
      ]);
      setBranches(calendar.data.branches);
      setHolidays(calendar.data.holidays);
      setAcademicYears(years.data.academic_years.map((year) => ({ id: year.id, name: year.name })));
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Academic calendar could not be loaded.");
    } finally {
      setBusy(false);
    }
  }

  useEffect(() => {
    if (institutionId) void load();
  }, [institutionId]);

  async function submit(event: FormEvent<HTMLFormElement>, path: string, values: Record<string, unknown>, success: string) {
    event.preventDefault();
    setBusy(true);
    setError("");
    try {
      await requestJson<Envelope<unknown>>(path, { method: "POST", body: JSON.stringify(values) }, institutionId);
      event.currentTarget.reset();
      setNotice(success);
      await load();
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Academic calendar entry could not be saved.");
    } finally {
      setBusy(false);
    }
  }

  if (!user) return <main className="student-page"><h1>{t("Academic calendar")}</h1>{error && <p className="notice notice-error">{translateMessage(error)}</p>}</main>;

  return (
    <main className="student-page">
      <header className="student-header">
        <p className="eyebrow">{t("Education Management System")}</p>
        <h1>{t("Academic calendar")}</h1>
        <p>{t("Manage institution branches, holidays and academic events.")}</p>
      </header>
      {error && <p className="notice notice-error" role="alert">{translateMessage(error)}</p>}
      {notice && <p className="notice" role="status">{translateMessage(notice)}</p>}
      {canManage && (
        <div className="student-grid">
          <section className="student-card">
            <h2>{t("Add branch")}</h2>
            <form className="form-grid" onSubmit={(event) => {
              const form = new FormData(event.currentTarget);
              void submit(event, "institution/branches", {
                name: form.get("name"), code: form.get("code") || null,
                address: form.get("address") || null, phone: form.get("phone") || null,
                email: form.get("email") || null,
              }, t("Branch added."));
            }}>
              <label>{t("Branch name")}<input name="name" required maxLength={120} /></label>
              <label>{t("Branch code")}<input name="code" maxLength={40} /></label>
              <label>{t("Address")}<input name="address" maxLength={500} /></label>
              <label>{t("Phone")}<input name="phone" maxLength={40} /></label>
              <label>{t("Email")}<input name="email" type="email" maxLength={180} /></label>
              <button disabled={busy} type="submit">{t("Add branch")}</button>
            </form>
          </section>
          <section className="student-card">
            <h2>{t("Add calendar entry")}</h2>
            <form className="form-grid" onSubmit={(event) => {
              const form = new FormData(event.currentTarget);
              void submit(event, "institution/academic-calendar", {
                academic_year_public_id: form.get("academic_year_public_id") || null,
                title: form.get("title"), title_bn: form.get("title_bn") || null,
                starts_on: form.get("starts_on"), ends_on: form.get("ends_on"),
                category: form.get("category"), status: "published",
              }, t("Calendar entry added."));
            }}>
              <label>{t("Academic year")}<select name="academic_year_public_id"><option value="">-</option>{academicYears.map((year) => <option key={year.id} value={year.id}>{year.name}</option>)}</select></label>
              <label>{t("Title")}<input name="title" required maxLength={180} /></label>
              <label>{t("Bengali title")}<input name="title_bn" maxLength={180} /></label>
              <label>{t("Start date")}<input name="starts_on" type="date" required /></label>
              <label>{t("End date")}<input name="ends_on" type="date" required /></label>
              <label>{t("Category")}<select name="category"><option value="holiday">{t("Holiday")}</option><option value="event">{t("Event")}</option><option value="exam">{t("Exam")}</option><option value="break">{t("Break")}</option><option value="other">{t("Other")}</option></select></label>
              <button disabled={busy} type="submit">{t("Add calendar entry")}</button>
            </form>
          </section>
        </div>
      )}
      <section className="student-card">
        <h2>{t("Branches")}</h2>
        <div className="table-wrap"><table><thead><tr><th>{t("Branch name")}</th><th>{t("Branch code")}</th><th>{t("Phone")}</th><th>{t("Status")}</th></tr></thead>
          <tbody>{branches.map((branch) => <tr key={branch.id}><td>{branch.name}</td><td>{branch.code ?? "-"}</td><td>{branch.phone ?? "-"}</td><td>{branch.status}</td></tr>)}</tbody></table></div>
      </section>
      <section className="student-card">
        <h2>{t("Academic calendar")}</h2>
        <div className="table-wrap"><table><thead><tr><th>{t("Title")}</th><th>{t("Category")}</th><th>{t("Start date")}</th><th>{t("End date")}</th><th>{t("Status")}</th></tr></thead>
          <tbody>{holidays.map((holiday) => <tr key={holiday.id}><td>{holiday.title}</td><td>{holiday.category}</td><td>{formatDate(holiday.starts_on)}</td><td>{formatDate(holiday.ends_on)}</td><td>{holiday.status}</td></tr>)}</tbody></table></div>
      </section>
    </main>
  );
}
