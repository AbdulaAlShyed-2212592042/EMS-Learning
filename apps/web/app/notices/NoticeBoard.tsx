"use client";

import { FormEvent, useEffect, useMemo, useState } from "react";
import { useLocale } from "../../lib/i18n";

interface Membership { status: string; institution: { id: string; name: string; status: string }; roles: string[] }
interface CurrentUser { name: string; email: string; memberships: Membership[] }
interface Notice { id: string; title: string; body: string; audience: string; priority: string; status: string; published_at: string | null; expires_at: string | null; read_at?: string | null }
interface ApiEnvelope<T> { data: T }
interface Failure { message?: string; errors?: Record<string, string[]> }

async function requestJson<T>(path: string, options: RequestInit = {}, institutionId = ""): Promise<T> {
  const response = await fetch(`/api/ems/${path}`, {
    ...options,
    headers: {
      Accept: "application/json",
      ...(options.body instanceof FormData ? {} : { "Content-Type": "application/json" }),
      ...(institutionId ? { "X-Institution-ID": institutionId } : {}),
      ...(options.headers ?? {}),
    },
  });
  const payload = await response.json().catch(() => ({}));
  if (!response.ok) {
    const failure = payload as Failure;
    throw new Error(failure.errors ? Object.values(failure.errors).flat().join(" ") : failure.message ?? `Request failed (${response.status}).`);
  }
  return payload as T;
}

export default function NoticeBoard() {
  const { t, translateMessage, formatDate } = useLocale();
  const [user, setUser] = useState<CurrentUser | null>(null);
  const [institutionId, setInstitutionId] = useState("");
  const [feed, setFeed] = useState<Notice[]>([]);
  const [managed, setManaged] = useState<Notice[]>([]);
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");

  const activeMemberships = useMemo(
    () => (user?.memberships ?? []).filter((membership) => membership.status === "active" && membership.institution.status === "active"),
    [user],
  );
  const canManage = activeMemberships.some((membership) => membership.institution.id === institutionId && membership.roles.includes("institution_admin"));

  useEffect(() => {
    void (async () => {
      try {
        const me = await requestJson<ApiEnvelope<CurrentUser>>("auth/me");
        setUser(me.data);
        const saved = window.localStorage.getItem("ems:selected-institution");
        const chosen = me.data.memberships.find((membership) => membership.institution.id === saved)
          ?? me.data.memberships.find((membership) => membership.status === "active" && membership.institution.status === "active");
        if (chosen) {
          setInstitutionId(chosen.institution.id);
          window.localStorage.setItem("ems:selected-institution", chosen.institution.id);
        }
      } catch (requestError) {
        setError(requestError instanceof Error ? requestError.message : "Account could not be loaded.");
      } finally {
        setLoading(false);
      }
    })();
  }, []);

  async function loadNotices(currentInstitutionId = institutionId) {
    if (!currentInstitutionId) return;
    setBusy(true);
    setError("");
    try {
      const feedResponse = await requestJson<ApiEnvelope<Notice[]>>("notices/feed", {}, currentInstitutionId);
      setFeed(feedResponse.data);
      if (canManage) {
        const managedResponse = await requestJson<ApiEnvelope<Notice[]>>("notices", {}, currentInstitutionId);
        setManaged(managedResponse.data);
      }
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Notices could not be loaded.");
    } finally {
      setBusy(false);
    }
  }

  useEffect(() => {
    if (institutionId) void loadNotices(institutionId);
  }, [institutionId, canManage]);

  async function handleLogin(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setBusy(true);
    setError("");
    const form = new FormData(event.currentTarget);
    try {
      const response = await fetch("/api/auth/login", {
        method: "POST",
        headers: { Accept: "application/json", "Content-Type": "application/json" },
        body: JSON.stringify({ email: form.get("email"), password: form.get("password"), device_name: "next-notices" }),
      });
      const payload = await response.json();
      if (!response.ok) throw new Error(payload.message ?? "Sign-in failed.");
      const me = await requestJson<ApiEnvelope<CurrentUser>>("auth/me");
      setUser(me.data);
      const chosen = me.data.memberships.find((membership) => membership.status === "active" && membership.institution.status === "active");
      if (chosen) {
        setInstitutionId(chosen.institution.id);
        window.localStorage.setItem("ems:selected-institution", chosen.institution.id);
      }
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Sign-in failed.");
    } finally {
      setBusy(false);
    }
  }

  async function createNotice(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setBusy(true);
    setError("");
    const form = new FormData(event.currentTarget);
    try {
      await requestJson<ApiEnvelope<Notice>>("notices", {
        method: "POST",
        body: JSON.stringify({
          title: form.get("title"),
          body: form.get("body"),
          audience: form.get("audience"),
          priority: form.get("priority"),
          status: form.get("publish") === "on" ? "published" : "draft",
          expires_at: form.get("expires_at") ? new Date(String(form.get("expires_at"))).toISOString() : null,
        }),
      }, institutionId);
      event.currentTarget.reset();
      setNotice(t("Notice created."));
      await loadNotices();
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Notice could not be created.");
    } finally {
      setBusy(false);
    }
  }

  async function markRead(noticeId: string) {
    setBusy(true);
    setError("");
    try {
      await requestJson<ApiEnvelope<unknown>>(`notices/${noticeId}/read`, { method: "POST", body: "{}" }, institutionId);
      await loadNotices();
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Notice could not be marked read.");
    } finally {
      setBusy(false);
    }
  }

  if (loading) return <main className="student-page"><p role="status">{t("Loading EMS account…")}</p></main>;
  if (!user) return (
    <main className="student-page student-login">
      <header className="student-header"><p className="eyebrow">{t("Education Management System")}</p><h1>{t("Notice board")}</h1></header>
      {error && <p className="notice notice-error" role="alert">{translateMessage(error)}</p>}
      <form className="student-card form-grid" onSubmit={handleLogin}>
        <label>{t("Email address")}<input name="email" required type="email" /></label>
        <label>{t("Password")}<input name="password" required type="password" /></label>
        <button disabled={busy} type="submit">{busy ? t("Signing in…") : t("Sign in")}</button>
      </form>
    </main>
  );

  return (
    <main className="student-page">
      <header className="student-header">
        <p className="eyebrow">{t("Education Management System")}</p>
        <h1>{t("Notice board")}</h1>
        {activeMemberships.length > 1 && (
          <label>{t("Institution")}<select value={institutionId} onChange={(event) => setInstitutionId(event.target.value)}>{activeMemberships.map((membership) => <option key={membership.institution.id} value={membership.institution.id}>{membership.institution.name}</option>)}</select></label>
        )}
      </header>
      {error && <p className="notice notice-error" role="alert">{translateMessage(error)}</p>}
      {notice && <p className="notice" role="status">{translateMessage(notice)}</p>}

      {canManage && (
        <section className="student-card">
          <h2>{t("Create notice")}</h2>
          <form className="form-grid" onSubmit={createNotice}>
            <label className="field-wide">{t("Notice title")}<input name="title" required /></label>
            <label className="field-wide">{t("Notice body")}<textarea name="body" required rows={4} /></label>
            <label>{t("Audience")}<select name="audience"><option value="all">{t("All")}</option><option value="students">{t("Students")}</option><option value="parents">{t("Parents")}</option><option value="teachers">{t("Teachers")}</option><option value="employees">{t("Employees")}</option><option value="staff">{t("Staff")}</option></select></label>
            <label>{t("Priority")}<select name="priority"><option value="normal">{t("Normal")}</option><option value="important">{t("Important")}</option><option value="emergency">{t("Emergency")}</option></select></label>
            <label>{t("Expires at")}<input name="expires_at" type="datetime-local" /></label>
            <label>{t("Publish notice")}<input name="publish" type="checkbox" /></label>
            <button className="field-wide" disabled={busy} type="submit">{t("Create notice")}</button>
          </form>
        </section>
      )}

      <section className="student-card">
        <h2>{t("Notice board")}</h2>
        {feed.length === 0 ? <p>{t("No matching records.")}</p> : (
          <div className="notice-feed">
            {feed.map((item) => (
              <article className={`notice-feed-card notice-priority-${item.priority}`} key={item.id}>
                <div className="notice-feed-heading">
                  <div><span className={`status-pill status-${item.priority}`}>{translateMessage(item.priority)}</span><h3>{item.title}</h3></div>
                  {item.published_at && <time>{formatDate(item.published_at.slice(0, 10))}</time>}
                </div>
                <p>{item.body}</p>
                <div className="notice-feed-footer">
                  <span>{translateMessage(item.audience)}</span>
                  {item.read_at ? <small>{t("Read")}</small> : <button className="button-secondary" disabled={busy} type="button" onClick={() => void markRead(item.id)}>{t("Mark as read")}</button>}
                </div>
              </article>
            ))}
          </div>
        )}
      </section>

      {canManage && managed.length > 0 && (
        <section className="student-card">
          <h2>{t("All notices")}</h2>
          <div className="student-table-wrap"><table className="student-table"><thead><tr><th>{t("Title")}</th><th>{t("Audience")}</th><th>{t("Priority")}</th><th>{t("Status")}</th><th>{t("Published")}</th><th>{t("Expires at")}</th></tr></thead><tbody>{managed.map((item) => (
            <tr key={item.id}><td>{item.title}</td><td>{translateMessage(item.audience)}</td><td>{translateMessage(item.priority)}</td><td>{translateMessage(item.status)}</td><td>{item.published_at ? formatDate(item.published_at.slice(0, 10)) : "—"}</td><td>{item.expires_at ? formatDate(item.expires_at.slice(0, 10)) : "—"}</td></tr>
          ))}</tbody></table></div>
        </section>
      )}
    </main>
  );
}
