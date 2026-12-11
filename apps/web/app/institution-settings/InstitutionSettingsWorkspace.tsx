"use client";

import { FormEvent, useEffect, useMemo, useState } from "react";
import { useLocale } from "../../lib/i18n";

interface Membership { status: string; institution: { id: string; name: string; status: string }; roles: string[] }
interface CurrentUser { memberships: Membership[] }
interface Envelope<T> { data: T }
interface InstitutionSettings {
  locale: "en" | "bn";
  date_format: "d-m-Y" | "Y-m-d" | "m/d/Y";
  timezone: string;
  currency: "BDT";
  receipt_footer: string | null;
  id_card_theme: "emerald" | "blue" | "maroon";
  id_card_footer: string | null;
  id_card_layout: "landscape" | "portrait";
}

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

export default function InstitutionSettingsWorkspace() {
  const { t, translateMessage } = useLocale();
  const [user, setUser] = useState<CurrentUser | null>(null);
  const [institutionId, setInstitutionId] = useState("");
  const [settings, setSettings] = useState<InstitutionSettings | null>(null);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");
  const [busy, setBusy] = useState(false);

  const memberships = useMemo(
    () => (user?.memberships ?? []).filter((item) => item.status === "active" && item.institution.status === "active"),
    [user],
  );
  const canManage = memberships.find((item) => item.institution.id === institutionId)?.roles.includes("institution_admin") ?? false;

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

  useEffect(() => {
    if (!institutionId) return;
    void (async () => {
      setBusy(true);
      setError("");
      try {
        const response = await requestJson<Envelope<InstitutionSettings>>("institution/settings", {}, institutionId);
        setSettings(response.data);
      } catch (requestError) {
        setError(requestError instanceof Error ? requestError.message : "Institution settings could not be loaded.");
      } finally {
        setBusy(false);
      }
    })();
  }, [institutionId]);

  async function save(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    setBusy(true);
    setError("");
    try {
      const response = await requestJson<Envelope<InstitutionSettings>>("institution/settings", {
        method: "PATCH",
        body: JSON.stringify({
          locale: form.get("locale"),
          date_format: form.get("date_format"),
          timezone: form.get("timezone"),
          receipt_footer: form.get("receipt_footer") || null,
          id_card_theme: form.get("id_card_theme"),
          id_card_footer: form.get("id_card_footer") || null,
          id_card_layout: form.get("id_card_layout"),
        }),
      }, institutionId);
      setSettings(response.data);
      setNotice("Institution settings updated.");
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Institution settings could not be saved.");
    } finally {
      setBusy(false);
    }
  }

  if (!user) return <main className="student-page"><h1>{t("Institution settings")}</h1>{error && <p className="notice notice-error">{translateMessage(error)}</p>}</main>;

  return (
    <main className="student-page">
      <header className="student-header">
        <p className="eyebrow">{t("Education Management System")}</p>
        <h1>{t("Institution settings")}</h1>
        <p>{t("Configure locale, date, timezone, currency, receipt footer and student ID-card branding.")}</p>
      </header>
      {error && <p className="notice notice-error" role="alert">{translateMessage(error)}</p>}
      {notice && <p className="notice" role="status">{translateMessage(notice)}</p>}
      {settings && (
        <section className="student-card">
          {canManage ? (
            <form className="form-grid" onSubmit={save}>
              <label>{t("Language")}<select name="locale" defaultValue={settings.locale}><option value="en">English</option><option value="bn">বাংলা</option></select></label>
              <label>{t("Date format")}<select name="date_format" defaultValue={settings.date_format}><option value="d-m-Y">DD-MM-YYYY</option><option value="Y-m-d">YYYY-MM-DD</option><option value="m/d/Y">MM/DD/YYYY</option></select></label>
              <label>{t("Timezone")}<input name="timezone" required defaultValue={settings.timezone} maxLength={60} /></label>
              <label>{t("Currency")}<input value={settings.currency} readOnly /></label>
              <label>{t("Receipt footer")}<textarea name="receipt_footer" maxLength={500} defaultValue={settings.receipt_footer ?? ""} /></label>
              <label>{t("ID-card color theme")}
                <select name="id_card_theme" defaultValue={settings.id_card_theme}>
                  <option value="emerald">{t("Emerald")}</option>
                  <option value="blue">{t("Blue")}</option>
                  <option value="maroon">{t("Maroon")}</option>
                </select>
              </label>
              <label>{t("ID-card footer")}<textarea name="id_card_footer" maxLength={200} defaultValue={settings.id_card_footer ?? ""} /></label>
              <label>{t("ID-card layout")}
                <select name="id_card_layout" defaultValue={settings.id_card_layout}>
                  <option value="landscape">{t("Landscape")}</option>
                  <option value="portrait">{t("Portrait")}</option>
                </select>
              </label>
              <button disabled={busy} type="submit">{busy ? t("Saving…") : t("Save settings")}</button>
            </form>
          ) : (
            <p>{t("Institution settings can only be changed by an institution administrator.")}</p>
          )}
        </section>
      )}
    </main>
  );
}
