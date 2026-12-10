"use client";

import { FormEvent, useEffect, useMemo, useState } from "react";
import { useLocale } from "../../lib/i18n";

interface Membership {
  status: string;
  institution: { id: string; name: string; status: string };
  roles: string[];
}

interface CurrentUser {
  name: string;
  email: string;
  memberships: Membership[];
}

interface ApiEnvelope<T> {
  data: T;
}

interface Failure {
  message?: string;
  errors?: Record<string, string[]>;
}

interface Category {
  public_id: string;
  name: string;
  description: string | null;
}

interface AvailableCopy {
  public_id: string;
  copy_number: string;
}

interface Book {
  public_id: string;
  title: string;
  author: string | null;
  isbn: string | null;
  category_public_id: string | null;
  category_name: string | null;
  total_copies: number;
  available_copies: number;
  issued_copies: number;
  late_fee_per_day_minor: number;
  available_copy_ids: AvailableCopy[];
}

interface Student {
  public_id: string;
  student_number: string;
  full_name: string;
}

interface Card {
  public_id: string;
  card_number: string;
  status: string;
  expires_on: string | null;
  student_public_id: string;
  student_number: string;
  student_name: string;
}

interface Fine {
  public_id: string;
  late_days: number;
  amount_minor: number;
  status: string;
}

interface Issue {
  public_id: string;
  book_title: string;
  copy_number: string;
  student_public_id: string;
  student_number: string;
  student_name: string;
  issued_at: string;
  due_on: string;
  returned_at: string | null;
  status: string;
  fine: Fine | null;
}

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

export default function LibraryWorkspace() {
  const { t, translateMessage, formatDate } = useLocale();
  const [user, setUser] = useState<CurrentUser | null>(null);
  const [institutionId, setInstitutionId] = useState("");
  const [categories, setCategories] = useState<Category[]>([]);
  const [books, setBooks] = useState<Book[]>([]);
  const [students, setStudents] = useState<Student[]>([]);
  const [cards, setCards] = useState<Card[]>([]);
  const [issues, setIssues] = useState<Issue[]>([]);
  const [bookPublicId, setBookPublicId] = useState("");
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");

  const activeMemberships = useMemo(
    () => (user?.memberships ?? []).filter((membership) => membership.status === "active" && membership.institution.status === "active"),
    [user],
  );
  const canManage = activeMemberships.some((membership) =>
    membership.institution.id === institutionId && (membership.roles.includes("institution_admin") || membership.roles.includes("librarian")),
  );
  const availableCopies = useMemo(
    () => books.find((book) => book.public_id === bookPublicId)?.available_copy_ids ?? [],
    [books, bookPublicId],
  );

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

  async function loadLibrary(currentInstitutionId = institutionId) {
    if (!currentInstitutionId) return;
    setBusy(true);
    setError("");
    try {
      const [categoryResponse, bookResponse, studentResponse, cardResponse, issueResponse] = await Promise.all([
        requestJson<ApiEnvelope<Category[]>>("library/categories", {}, currentInstitutionId),
        requestJson<ApiEnvelope<Book[]>>("library/books", {}, currentInstitutionId),
        requestJson<ApiEnvelope<Student[]>>("library/students", {}, currentInstitutionId),
        requestJson<ApiEnvelope<Card[]>>("library/cards", {}, currentInstitutionId),
        requestJson<ApiEnvelope<Issue[]>>("library/issues", {}, currentInstitutionId),
      ]);
      setCategories(categoryResponse.data);
      setBooks(bookResponse.data);
      setStudents(studentResponse.data);
      setCards(cardResponse.data);
      setIssues(issueResponse.data);
      setBookPublicId((selected) => bookResponse.data.some((book) => book.public_id === selected) ? selected : bookResponse.data[0]?.public_id ?? "");
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Library records could not be loaded.");
    } finally {
      setBusy(false);
    }
  }

  useEffect(() => {
    if (institutionId) void loadLibrary(institutionId);
  }, [institutionId]);

  async function signIn(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setBusy(true);
    setError("");
    const form = new FormData(event.currentTarget);
    try {
      const response = await fetch("/api/auth/login", {
        method: "POST",
        headers: { Accept: "application/json", "Content-Type": "application/json" },
        body: JSON.stringify({ email: form.get("email"), password: form.get("password"), device_name: "next-library" }),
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

  async function submitForm(
    event: FormEvent<HTMLFormElement>,
    path: string,
    successMessage: string,
    values: Record<string, unknown>,
  ) {
    event.preventDefault();
    setBusy(true);
    setError("");
    const form = event.currentTarget;
    try {
      await requestJson<ApiEnvelope<unknown>>(path, { method: "POST", body: JSON.stringify(values) }, institutionId);
      form.reset();
      setNotice(successMessage);
      await loadLibrary();
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Library record could not be saved.");
    } finally {
      setBusy(false);
    }
  }

  async function changeCardStatus(card: Card) {
    const status = card.status === "active" ? "suspended" : "active";
    setBusy(true);
    setError("");
    try {
      await requestJson<ApiEnvelope<Card>>(`library/cards/${card.public_id}`, {
        method: "PATCH",
        body: JSON.stringify({ status }),
      }, institutionId);
      setNotice(t(status === "active" ? "Card reactivated." : "Card suspended."));
      await loadLibrary();
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Card status could not be changed.");
    } finally {
      setBusy(false);
    }
  }

  async function returnIssue(issue: Issue) {
    setBusy(true);
    setError("");
    try {
      await requestJson<ApiEnvelope<Issue>>(`library/issues/${issue.public_id}/return`, {
        method: "POST",
        body: "{}",
      }, institutionId);
      setNotice(t("Book returned."));
      await loadLibrary();
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Book could not be returned.");
    } finally {
      setBusy(false);
    }
  }

  if (loading) return <main className="student-page"><p role="status">{t("Loading EMS account…")}</p></main>;
  if (!user) return (
    <main className="student-page student-login">
      <header className="student-header"><p className="eyebrow">{t("Education Management System")}</p><h1>{t("Library management")}</h1></header>
      {error && <p className="notice notice-error" role="alert">{translateMessage(error)}</p>}
      <form className="student-card form-grid" onSubmit={signIn}>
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
        <h1>{t("Library management")}</h1>
        <p>{t("Catalog, student cards, borrowing, returns and overdue fines.")}</p>
        {activeMemberships.length > 1 && (
          <label>{t("Institution")}<select value={institutionId} onChange={(event) => setInstitutionId(event.target.value)}>{activeMemberships.map((membership) => <option key={membership.institution.id} value={membership.institution.id}>{membership.institution.name}</option>)}</select></label>
        )}
      </header>
      {error && <p className="notice notice-error" role="alert">{translateMessage(error)}</p>}
      {notice && <p className="notice" role="status">{translateMessage(notice)}</p>}
      {!canManage && <p className="notice">{t("Library access is restricted to administrators and librarians.")}</p>}

      {canManage && (
        <div className="student-grid">
          <section className="student-card">
            <h2>{t("Add book category")}</h2>
            <form className="form-grid" onSubmit={(event) => {
              const form = new FormData(event.currentTarget);
              void submitForm(event, "library/categories", t("Category added."), {
                name: form.get("name"),
                description: form.get("description") || null,
              });
            }}>
              <label>{t("Category name")}<input name="name" required maxLength={120} /></label>
              <label>{t("Description")}<input name="description" /></label>
              <button disabled={busy} type="submit">{t("Save category")}</button>
            </form>
          </section>
          <section className="student-card">
            <h2>{t("Add book")}</h2>
            <form className="form-grid" onSubmit={(event) => {
              const form = new FormData(event.currentTarget);
              void submitForm(event, "library/books", t("Book added."), {
                title: form.get("title"),
                author: form.get("author") || null,
                isbn: form.get("isbn") || null,
                category_public_id: form.get("category_public_id") || null,
                total_copies: Number(form.get("total_copies")),
                late_fee_per_day_minor: Number(form.get("late_fee_per_day_minor") || 0),
              });
            }}>
              <label>{t("Book title")}<input name="title" required maxLength={255} /></label>
              <label>{t("Author")}<input name="author" /></label>
              <label>{t("ISBN")}<input name="isbn" /></label>
              <label>{t("Category")}<select name="category_public_id"><option value="">{t("Uncategorized")}</option>{categories.map((category) => <option key={category.public_id} value={category.public_id}>{category.name}</option>)}</select></label>
              <label>{t("Number of copies")}<input name="total_copies" type="number" min="1" max="1000" defaultValue="1" required /></label>
              <label>{t("Daily late fee (minor units)")}<input name="late_fee_per_day_minor" type="number" min="0" defaultValue="0" /></label>
              <button disabled={busy} type="submit">{t("Add book")}</button>
            </form>
          </section>
          <section className="student-card">
            <h2>{t("Issue library card")}</h2>
            <form className="form-grid" onSubmit={(event) => {
              const form = new FormData(event.currentTarget);
              void submitForm(event, "library/cards", t("Library card issued."), {
                student_public_id: form.get("student_public_id"),
                card_number: form.get("card_number") || null,
                expires_on: form.get("expires_on") || null,
              });
            }}>
              <label>{t("Student")}<select name="student_public_id" required><option value="">{t("Select student")}</option>{students.map((student) => <option key={student.public_id} value={student.public_id}>{student.student_number} · {student.full_name}</option>)}</select></label>
              <label>{t("Card number (optional)")}<input name="card_number" /></label>
              <label>{t("Expires on")}<input name="expires_on" type="date" /></label>
              <button disabled={busy || students.length === 0} type="submit">{t("Issue library card")}</button>
            </form>
          </section>
          <section className="student-card">
            <h2>{t("Issue a book")}</h2>
            <form className="form-grid" onSubmit={(event) => {
              const form = new FormData(event.currentTarget);
              void submitForm(event, "library/issues", t("Book issued."), {
                card_public_id: form.get("card_public_id"),
                copy_public_id: form.get("copy_public_id"),
                due_on: form.get("due_on"),
              });
            }}>
              <label>{t("Active library card")}<select name="card_public_id" required><option value="">{t("Select card")}</option>{cards.filter((card) => card.status === "active").map((card) => <option key={card.public_id} value={card.public_id}>{card.card_number} · {card.student_name}</option>)}</select></label>
              <label>{t("Book")}<select name="book" value={bookPublicId} onChange={(event) => setBookPublicId(event.target.value)} required><option value="">{t("Select book")}</option>{books.filter((book) => book.available_copies > 0).map((book) => <option key={book.public_id} value={book.public_id}>{book.title} ({book.available_copies})</option>)}</select></label>
              <label>{t("Copy")}<select name="copy_public_id" required><option value="">{t("Select copy")}</option>{availableCopies.map((copy) => <option key={copy.public_id} value={copy.public_id}>{copy.copy_number}</option>)}</select></label>
              <label>{t("Due date")}<input name="due_on" type="date" min={new Date().toISOString().slice(0, 10)} defaultValue={new Date(Date.now() + 14 * 86400000).toISOString().slice(0, 10)} required /></label>
              <button disabled={busy || cards.length === 0 || availableCopies.length === 0} type="submit">{t("Issue book")}</button>
            </form>
          </section>
        </div>
      )}

      <section className="student-card">
        <div className="section-heading"><h2>{t("Books")}</h2><button disabled={busy} onClick={() => void loadLibrary()} type="button">{t("Refresh")}</button></div>
        {books.length === 0 ? <p>{t("No books in the library catalog.")}</p> : (
          <div className="table-scroll"><table><thead><tr><th>{t("Book title")}</th><th>{t("Category")}</th><th>{t("Author")}</th><th>{t("Copies")}</th><th>{t("Available")}</th><th>{t("Issued")}</th></tr></thead><tbody>
            {books.map((book) => <tr key={book.public_id}><td>{book.title}</td><td>{book.category_name ?? "—"}</td><td>{book.author ?? "—"}</td><td>{book.total_copies}</td><td>{book.available_copies}</td><td>{book.issued_copies}</td></tr>)}
          </tbody></table></div>
        )}
      </section>

      <section className="student-card">
        <h2>{t("Student library cards")}</h2>
        {cards.length === 0 ? <p>{t("No library cards issued.")}</p> : (
          <div className="table-scroll"><table><thead><tr><th>{t("Card number")}</th><th>{t("Student")}</th><th>{t("Status")}</th><th>{t("Expires on")}</th>{canManage && <th>{t("Actions")}</th>}</tr></thead><tbody>
            {cards.map((card) => <tr key={card.public_id}><td>{card.card_number}</td><td>{card.student_number} · {card.student_name}</td><td>{t(card.status === "active" ? "Active" : card.status === "suspended" ? "Suspended" : "Expired")}</td><td>{card.expires_on ? formatDate(card.expires_on) : "—"}</td>{canManage && <td>{card.status !== "expired" && <button disabled={busy} onClick={() => void changeCardStatus(card)} type="button">{t(card.status === "active" ? "Suspend card" : "Reactivate card")}</button>}</td>}</tr>)}
          </tbody></table></div>
        )}
      </section>

      <section className="student-card">
        <h2>{t("Issue and return history")}</h2>
        {issues.length === 0 ? <p>{t("No library issues recorded.")}</p> : (
          <div className="table-scroll"><table><thead><tr><th>{t("Book")}</th><th>{t("Copy")}</th><th>{t("Student")}</th><th>{t("Issued")}</th><th>{t("Due date")}</th><th>{t("Status")}</th><th>{t("Fine (minor units)")}</th>{canManage && <th>{t("Actions")}</th>}</tr></thead><tbody>
            {issues.map((issue) => <tr key={issue.public_id}><td>{issue.book_title}</td><td>{issue.copy_number}</td><td>{issue.student_number} · {issue.student_name}</td><td>{formatDate(issue.issued_at)}</td><td>{formatDate(issue.due_on)}</td><td>{t(issue.status === "active" ? "Active" : "Returned")}</td><td>{issue.fine ? `${issue.fine.amount_minor} · ${issue.fine.late_days} ${t("days")}` : "—"}</td>{canManage && <td>{issue.status === "active" && <button disabled={busy} onClick={() => void returnIssue(issue)} type="button">{t("Return book")}</button>}</td>}</tr>)}
          </tbody></table></div>
        )}
      </section>
    </main>
  );
}
