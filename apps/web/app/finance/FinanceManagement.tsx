"use client";

import { FormEvent, useCallback, useEffect, useMemo, useState } from "react";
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

interface FeeCategory {
  public_id: string;
  name: string;
  description: string | null;
  frequency: "monthly" | "one_off";
  amount_minor: number;
  due_day: number;
  grace_days: number;
  late_fee_minor: number;
  is_active: boolean;
}

interface StudentOption {
  public_id: string;
  student_number: string;
  full_name: string;
}

interface ClassOption {
  public_id: string;
  name: string;
}

interface AcademicYearOption {
  public_id: string;
  name: string;
  status: string;
  starts_on: string;
  ends_on: string;
}

interface Assignment {
  public_id: string;
  status: string;
  starts_on: string;
  ends_on: string | null;
  amount_minor: number | null;
  academic_year_public_id: string | null;
  academic_year_name: string | null;
  category_name: string;
  frequency: "monthly" | "one_off";
  student_public_id: string | null;
  student_name: string | null;
  class_public_id: string | null;
  class_name: string | null;
}

interface Invoice {
  public_id: string;
  invoice_number: string;
  category_name: string;
  billing_period: string;
  amount_minor: number;
  scholarship_discount_minor: number;
  manual_discount_minor: number;
  late_fee_minor: number;
  total_minor: number;
  settled_minor: number;
  due_date: string;
  status: string;
  academic_year_public_id: string;
  academic_year_name: string;
  class_public_id: string | null;
  class_name: string | null;
  student_public_id: string;
  student_number: string;
  student_name: string;
}

interface Payment {
  public_id: string;
  amount_minor: number;
  method: string;
  reference: string | null;
  payment_date: string;
  status: string;
  reason: string | null;
  refunded_minor: number;
  student_public_id: string;
  student_number: string;
  student_name: string;
}

interface Refund {
  public_id: string;
  amount_minor: number;
  status: string;
  reason: string;
  decision_reason: string | null;
  payment_public_id: string;
  student_number: string;
  student_name: string;
}

interface Receipt {
  public_id: string;
  receipt_number: string;
  amount_minor: number;
  currency: string;
  status: string;
  snapshot: { student_name?: string; student_number?: string; payment_method?: string };
  issued_at: string;
  student_number: string;
  student_name: string;
}

interface ReceiptDetails extends Receipt {
  snapshot: {
    institution_name?: string;
    receipt_title_en?: string;
    receipt_title_bn?: string;
    student_name?: string;
    student_number?: string;
    payment_method?: string;
    payment_date?: string;
    allocations?: Array<{
      invoice_number?: string;
      category_name?: string;
      amount_minor?: number;
      academic_year_name?: string | null;
      class_name?: string | null;
      section_name?: string | null;
    }>;
  };
  cancellation_reason: string | null;
}

interface InvoiceFilters {
  from_date: string;
  to_date: string;
  academic_year_public_id: string;
  class_public_id: string;
  status: string;
  period: string;
}

interface Page<T> {
  data: T[];
  current_page: number;
  last_page: number;
  total: number;
}

interface FinanceReport {
  invoice_count: number;
  billed_minor: number;
  settled_minor: number;
  outstanding_minor: number;
  collections: {
    today_minor: number;
    month_minor: number;
    year_minor: number;
  };
  overdue: number;
  pending_payments: number;
  pending_refunds: number;
}

interface LedgerAccount {
  public_id: string;
  account_type: "bank" | "cash" | "income" | "expense" | "equity";
  name: string;
  reference: string | null;
  currency: string;
  is_active: number;
  balance_minor: number;
}

interface LedgerTransaction {
  public_id: string;
  id: number;
  transaction_type: "income" | "expense" | "opening_balance" | "transfer" | "reversal";
  amount_minor: number;
  occurred_on: string;
  reference: string | null;
  description: string | null;
  status: number;
  posted_at: string | null;
  reversal_of_transaction_id: number | null;
}

interface LedgerPeriodReport {
  period: string;
  income_minor: number;
  expense_minor: number;
  transaction_count: number;
  net_minor: number;
}

interface InvoiceDetails {
  invoice: Pick<Invoice, "public_id" | "invoice_number" | "status">;
  scholarships: Array<{ public_id: string; name: string; amount_minor: number }>;
  allocations: Array<{
    allocation_type: string;
    amount_minor: number;
    payment_public_id: string;
    payment_status: string;
    payment_date: string;
  }>;
  adjustments: Array<{
    public_id: string;
    adjustment_type: string;
    amount_minor: number | null;
    previous_due_date: string | null;
    new_due_date: string | null;
    reason: string;
    status: string;
    created_by: number;
    decided_by: number | null;
    decision_reason: string | null;
    created_at: string;
  }>;
}

const emptyInvoiceFilters: InvoiceFilters = {
  from_date: "",
  to_date: "",
  academic_year_public_id: "",
  class_public_id: "",
  status: "",
  period: "",
};

async function requestJson<T>(
  path: string,
  options: { method?: string; body?: unknown } = {},
  institutionId?: string,
): Promise<T> {
  const headers = new Headers({ Accept: "application/json" });
  if (institutionId) headers.set("X-Institution-ID", institutionId);
  if (options.body !== undefined) headers.set("Content-Type", "application/json");
  const response = await fetch(`/api/ems/${path}`, {
    method: options.method ?? "GET",
    headers,
    body: options.body === undefined ? undefined : JSON.stringify(options.body),
    cache: "no-store",
  });
  const text = await response.text();
  let payload: unknown = {};
  if (text) {
    try {
      payload = JSON.parse(text);
    } catch {
      throw new Error(`The EMS API returned an unreadable response (${response.status}).`);
    }
  }
  if (!response.ok) {
    const failure = payload as Failure;
    throw new Error(
      (failure.errors ? Object.values(failure.errors).flat().join(" ") : "")
      || failure.message
      || `The EMS API request failed (${response.status}).`,
    );
  }
  return payload as T;
}

function toMinorUnits(value: FormDataEntryValue | null): number {
  const amount = Number(value);
  if (!Number.isFinite(amount) || amount <= 0) throw new Error("Enter an amount greater than zero.");
  return Math.round(amount * 100);
}

function toOptionalMinorUnits(value: FormDataEntryValue | null): number {
  if (value === null || value === "") return 0;
  const amount = Number(value);
  if (!Number.isFinite(amount) || amount < 0) throw new Error("Enter a non-negative amount.");
  return Math.round(amount * 100);
}

function localToday(): string {
  const date = new Date();
  return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(date.getDate()).padStart(2, "0")}`;
}

export default function FinanceManagement() {
  const { t, translateMessage, formatDate, formatNumber, formatMoney } = useLocale();
  const [user, setUser] = useState<CurrentUser | null>(null);
  const [institutionId, setInstitutionId] = useState("");
  const [categories, setCategories] = useState<FeeCategory[]>([]);
  const [students, setStudents] = useState<StudentOption[]>([]);
  const [classes, setClasses] = useState<ClassOption[]>([]);
  const [academicYears, setAcademicYears] = useState<AcademicYearOption[]>([]);
  const [assignments, setAssignments] = useState<Assignment[]>([]);
  const [invoices, setInvoices] = useState<Page<Invoice> | null>(null);
  const [payments, setPayments] = useState<Page<Payment> | null>(null);
  const [refunds, setRefunds] = useState<Page<Refund> | null>(null);
  const [receipts, setReceipts] = useState<Page<Receipt> | null>(null);
  const [report, setReport] = useState<FinanceReport | null>(null);
  const [invoiceDetails, setInvoiceDetails] = useState<InvoiceDetails | null>(null);
  const [receiptDetails, setReceiptDetails] = useState<ReceiptDetails | null>(null);
  const [ledgerAccounts, setLedgerAccounts] = useState<LedgerAccount[]>([]);
  const [ledgerTransactions, setLedgerTransactions] = useState<LedgerTransaction[]>([]);
  const [ledgerReport, setLedgerReport] = useState<LedgerPeriodReport[]>([]);
  const [editingCategoryId, setEditingCategoryId] = useState("");
  const [invoicePage, setInvoicePage] = useState(1);
  const [paymentStudentId, setPaymentStudentId] = useState("");
  const [assignmentTarget, setAssignmentTarget] = useState<"student" | "class">("student");
  const [invoiceFilterDraft, setInvoiceFilterDraft] = useState<InvoiceFilters>(emptyInvoiceFilters);
  const [invoiceFilters, setInvoiceFilters] = useState<InvoiceFilters>(emptyInvoiceFilters);
  const [period, setPeriod] = useState(() => new Date().toISOString().slice(0, 7));
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");

  const activeMemberships = useMemo(
    () => (user?.memberships ?? []).filter(
      (item) => item.status === "active" && item.institution.status === "active",
    ),
    [user],
  );
  const membership = activeMemberships.find((item) => item.institution.id === institutionId);
  const roles = membership?.roles ?? [];
  const hasLedgerRole = roles.includes("institution_admin") || roles.includes("accountant");
  const canWrite = hasLedgerRole;
  const canManageMembers = roles.includes("institution_admin");
  const editingCategory = categories.find((category) => category.public_id === editingCategoryId);

  const loadUser = useCallback(async (): Promise<boolean> => {
    try {
      const response = await requestJson<ApiEnvelope<CurrentUser>>("auth/me");
      setUser(response.data);
      setError("");
      return true;
    } catch (requestError) {
      setUser(null);
      const message = requestError instanceof Error ? requestError.message : "Could not load the account.";
      if (!message.toLowerCase().includes("unauthenticated")) setError(message);
      return false;
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    void loadUser();
  }, [loadUser]);

  useEffect(() => {
    if (!activeMemberships.length) {
      setInstitutionId("");
      return;
    }
    const saved = window.localStorage.getItem("ems:selected-institution");
    const match = activeMemberships.find((item) => item.institution.id === saved);
    setInstitutionId(match?.institution.id ?? activeMemberships[0].institution.id);
  }, [activeMemberships]);

  const loadData = useCallback(async (page = 1) => {
    if (!institutionId || !hasLedgerRole) return;
    setBusy(true);
    setError("");
    try {
      const filters = new URLSearchParams();
      Object.entries(invoiceFilters).forEach(([key, value]) => {
        if (value) filters.set(key, value);
      });
      filters.set("page", String(page));
      const filterQuery = filters.toString();
      const reportFilters = new URLSearchParams();
      ["from_date", "to_date", "academic_year_public_id", "class_public_id"].forEach((key) => {
        const value = invoiceFilters[key as keyof InvoiceFilters];
        if (value) reportFilters.set(key, value);
      });
      const [
        categoryResponse,
        studentResponse,
        classResponse,
        academicYearResponse,
        assignmentResponse,
        invoiceResponse,
        paymentResponse,
        refundResponse,
        receiptResponse,
        reportResponse,
        ledgerAccountResponse,
        ledgerTransactionResponse,
        ledgerReportResponse,
      ] =
        await Promise.all([
          requestJson<ApiEnvelope<FeeCategory[]>>("finance/categories", {}, institutionId),
          requestJson<ApiEnvelope<StudentOption[]>>("finance/students", {}, institutionId),
          requestJson<ApiEnvelope<ClassOption[]>>("finance/classes", {}, institutionId),
          requestJson<ApiEnvelope<AcademicYearOption[]>>("finance/academic-years", {}, institutionId),
          requestJson<ApiEnvelope<Assignment[]>>("finance/assignments", {}, institutionId),
          requestJson<Page<Invoice>>(`finance/invoices?${filterQuery}`, {}, institutionId),
          requestJson<Page<Payment>>("finance/payments", {}, institutionId),
          requestJson<Page<Refund>>("finance/refunds", {}, institutionId),
          requestJson<Page<Receipt>>("finance/receipts", {}, institutionId),
          requestJson<ApiEnvelope<FinanceReport>>(
            `finance/reports${reportFilters.size ? `?${reportFilters.toString()}` : ""}`,
            {},
            institutionId,
          ),
          requestJson<ApiEnvelope<LedgerAccount[]>>("finance/accounts", {}, institutionId),
          requestJson<ApiEnvelope<LedgerTransaction[]>>("finance/transactions", {}, institutionId),
          requestJson<ApiEnvelope<LedgerPeriodReport[]>>("finance/ledger-reports?group_by=monthly", {}, institutionId),
        ]);
      setCategories(categoryResponse.data);
      setStudents(studentResponse.data);
      setClasses(classResponse.data);
      setAcademicYears(academicYearResponse.data);
      setAssignments(assignmentResponse.data);
      setInvoices(invoiceResponse);
      setPayments(paymentResponse);
      setRefunds(refundResponse);
      setReceipts(receiptResponse);
      setReport(reportResponse.data);
      setLedgerAccounts(ledgerAccountResponse.data);
      setLedgerTransactions(ledgerTransactionResponse.data);
      setLedgerReport(ledgerReportResponse.data);
      setInvoicePage(page);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Could not load finance records.");
    } finally {
      setBusy(false);
    }
  }, [institutionId, hasLedgerRole, invoiceFilters]);

  useEffect(() => {
    if (institutionId && hasLedgerRole) {
      window.localStorage.setItem("ems:selected-institution", institutionId);
      void loadData(1);
    }
  }, [institutionId, hasLedgerRole, loadData]);

  async function submit(
    event: FormEvent<HTMLFormElement>,
    action: (data: FormData) => Promise<void>,
  ) {
    event.preventDefault();
    const form = event.currentTarget;
    setBusy(true);
    setError("");
    setNotice("");
    try {
      await action(new FormData(form));
      form.reset();
      setPaymentStudentId("");
      setAssignmentTarget("student");
      await loadData(1);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "The finance action failed.");
    } finally {
      setBusy(false);
    }
  }

  async function handleLogin(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setBusy(true);
    setError("");
    const data = new FormData(event.currentTarget);
    try {
      const response = await fetch("/api/auth/login", {
        method: "POST",
        headers: { Accept: "application/json", "Content-Type": "application/json" },
        body: JSON.stringify({
          email: data.get("email"),
          password: data.get("password"),
          device_name: "ems-web",
        }),
      });
      if (!response.ok) {
        const failure = (await response.json()) as Failure;
        throw new Error(failure.message ?? "Sign-in failed.");
      }
      if (!(await loadUser())) throw new Error("Sign-in succeeded, but the account profile could not be loaded.");
      setNotice("Signed in successfully.");
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Sign-in failed.");
    } finally {
      setBusy(false);
    }
  }

  async function handleLogout() {
    setBusy(true);
    setError("");
    try {
      const response = await fetch("/api/auth/logout", { method: "POST", headers: { Accept: "application/json" } });
      if (!response.ok) throw new Error("Sign out failed.");
      setUser(null);
      setInstitutionId("");
      window.localStorage.removeItem("ems:selected-institution");
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Sign out failed.");
    } finally {
      setBusy(false);
    }
  }

  async function verifyPayment(paymentId: string) {
    setBusy(true);
    setError("");
    try {
      await requestJson(`finance/payments/${paymentId}/verify`, { method: "POST", body: {} }, institutionId);
      setNotice("Payment verified and receipt issued.");
      await loadData(1);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Could not verify payment.");
    } finally {
      setBusy(false);
    }
  }

  async function rejectPayment(paymentId: string) {
    const reason = window.prompt(t("Why is this payment being rejected?"));
    if (!reason?.trim()) return;
    setBusy(true);
    setError("");
    try {
      await requestJson(
        `finance/payments/${paymentId}/reject`,
        { method: "POST", body: { reason: reason.trim() } },
        institutionId,
      );
      setNotice("Payment rejected with an audit reason.");
      await loadData(1);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Could not reject payment.");
    } finally {
      setBusy(false);
    }
  }

  async function approveRefund(refundId: string) {
    setBusy(true);
    setError("");
    try {
      await requestJson(`finance/refunds/${refundId}/approve`, { method: "POST", body: {} }, institutionId);
      setNotice("Refund approved and invoice allocations reversed.");
      await loadData(1);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Could not approve refund.");
    } finally {
      setBusy(false);
    }
  }

  async function rejectRefund(refundId: string) {
    const reason = window.prompt(t("Why is this refund being rejected?"));
    if (!reason?.trim()) return;
    setBusy(true);
    setError("");
    try {
      await requestJson(
        `finance/refunds/${refundId}/reject`,
        { method: "POST", body: { reason: reason.trim() } },
        institutionId,
      );
      setNotice("Refund request rejected with an audit reason.");
      await loadData(1);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Could not reject refund.");
    } finally {
      setBusy(false);
    }
  }

  async function decideAdjustment(adjustmentId: string, decision: "approve" | "reject") {
    const reason = decision === "reject"
      ? window.prompt(t("Why is this invoice adjustment being rejected?"))
      : null;
    if (decision === "reject" && !reason?.trim()) return;
    setBusy(true);
    setError("");
    try {
      await requestJson(
        `finance/adjustments/${adjustmentId}/${decision}`,
        { method: "POST", body: reason ? { reason: reason.trim() } : {} },
        institutionId,
      );
      setNotice(translateMessage(decision === "approve" ? "Invoice adjustment approved." : "Invoice adjustment rejected."));
      await loadData(1);
      if (invoiceDetails) await showInvoice(invoiceDetails.invoice.public_id);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Could not decide invoice adjustment.");
    } finally {
      setBusy(false);
    }
  }

  async function showInvoice(invoiceId: string) {
    setError("");
    try {
      const response = await requestJson<ApiEnvelope<InvoiceDetails>>(
        `finance/invoices/${invoiceId}`,
        {},
        institutionId,
      );
      setInvoiceDetails(response.data);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Could not load invoice details.");
    }
  }

  async function showReceipt(receiptId: string) {
    setError("");
    try {
      const response = await requestJson<ApiEnvelope<ReceiptDetails>>(
        `finance/receipts/${receiptId}`,
        {},
        institutionId,
      );
      setReceiptDetails(response.data);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Could not load receipt details.");
    }
  }

  async function downloadReceipt(receiptId: string, receiptNumber: string) {
    setBusy(true);
    setError("");
    try {
      const response = await fetch(`/api/ems/finance/receipts/${receiptId}/pdf`, {
        headers: { Accept: "application/pdf", "X-Institution-ID": institutionId },
        cache: "no-store",
      });
      if (!response.ok) {
        const text = await response.text();
        let message = `The EMS API request failed (${response.status}).`;
        if (text) {
          try {
            const failure = JSON.parse(text) as Failure;
            message = failure.message ?? message;
          } catch {
            throw new Error(`The EMS API returned an unreadable response (${response.status}).`);
          }
        }
        throw new Error(message);
      }
      const url = window.URL.createObjectURL(await response.blob());
      const link = document.createElement("a");
      link.href = url;
      link.download = `${receiptNumber}.pdf`;
      link.click();
      window.setTimeout(() => window.URL.revokeObjectURL(url), 1000);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Could not download receipt.");
    } finally {
      setBusy(false);
    }
  }

  async function downloadReport() {
    setBusy(true);
    setError("");
    try {
      const query = new URLSearchParams();
      ["from_date", "to_date", "academic_year_public_id", "class_public_id"].forEach((key) => {
        const value = invoiceFilters[key as keyof InvoiceFilters];
        if (value) query.set(key, value);
      });
      const response = await fetch(`/api/ems/finance/reports/export.csv?${query.toString()}`, {
        headers: { Accept: "text/csv", "X-Institution-ID": institutionId },
        cache: "no-store",
      });
      if (!response.ok) {
        const text = await response.text();
        let message = `The EMS API request failed (${response.status}).`;
        if (text) {
          try {
            const failure = JSON.parse(text) as Failure;
            message = failure.message ?? message;
          } catch {
            throw new Error(`The EMS API returned an unreadable response (${response.status}).`);
          }
        }
        throw new Error(message);
      }
      const url = window.URL.createObjectURL(await response.blob());
      const link = document.createElement("a");
      link.href = url;
      link.download = "finance-report.csv";
      document.body.appendChild(link);
      link.click();
      link.remove();
      window.setTimeout(() => window.URL.revokeObjectURL(url), 1000);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Could not export finance report.");
    } finally {
      setBusy(false);
    }
  }

  async function toggleCategory(category: FeeCategory) {
    setBusy(true);
    setError("");
    try {
      await requestJson(
        `finance/categories/${category.public_id}`,
        { method: "PATCH", body: { is_active: !category.is_active } },
        institutionId,
      );
      setNotice(translateMessage(category.is_active ? "Fee category deactivated." : "Fee category activated."));
      await loadData(1);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Could not update fee category.");
    } finally {
      setBusy(false);
    }
  }

  if (loading) return <main className="student-page"><p role="status">{t("Loading EMS account…")}</p></main>;

  if (!user) {
    return (
      <main className="student-page student-login">
        <header className="student-header">
          <p className="eyebrow">{t("Education Management System")}</p>
          <h1>{t("Fees and payments")}</h1>
          <p>{t("Sign in with an institution administrator or accountant account.")}</p>
        </header>
        {error && <p className="student-alert student-alert-error" role="alert">{translateMessage(error)}</p>}
        <form className="student-card form-grid" onSubmit={(event) => void handleLogin(event)}>
          <label>{t("Email address")}<input autoComplete="username" name="email" required type="email" /></label>
          <label>{t("Password")}<input autoComplete="current-password" name="password" required type="password" /></label>
          <button disabled={busy} type="submit">{busy ? t("Signing in…") : t("Sign in")}</button>
        </form>
      </main>
    );
  }

  return (
    <main className="student-page finance-page">
      <header className="student-topbar">
        <div>
          <p className="eyebrow">{t("Education Management System")}</p>
          <h1>{t("Fees and payments")}</h1>
          <p>{t("Manage fee categories, invoices, verified payments, refunds, and receipts.")}</p>
        </div>
        <div className="student-account">
          <span>{user.name} · {user.email}</span>
          <button className="button-secondary" disabled={busy} onClick={() => void handleLogout()} type="button">{t("Sign out")}</button>
        </div>
      </header>
      {error && <p className="student-alert student-alert-error" role="alert">{translateMessage(error)}</p>}
      {notice && <p className="student-alert student-alert-success" role="status">{translateMessage(notice)}</p>}

      {activeMemberships.length === 0 ? (
        <section className="student-card">
          <h2>{t("No active institution")}</h2>
          <p>{t("Finance access is available after institution approval and membership activation.")}</p>
        </section>
      ) : (
        <>
          <section className="student-toolbar student-card">
            <label>
              {t("Institution")}{" "}<select onChange={(event) => setInstitutionId(event.target.value)} value={institutionId}>
                {activeMemberships.map((item) => (
                  <option key={item.institution.id} value={item.institution.id}>{item.institution.name}</option>
                ))}
              </select>
            </label>
            <p>{t("Role:")}{" "}<strong>{roles.join(", ") || "member"}</strong></p>
            <button className="button-secondary" disabled={busy} onClick={() => void loadData(1)} type="button">{t("Refresh")}</button>
          </section>

          {!hasLedgerRole ? (
            <section className="student-card">
              <h2>{t("Institution finance access unavailable")}</h2>
              <p>{t("Institution-wide ledger access is limited to authorized administrators and accountants.")}</p>
            </section>
          ) : (
            <>
              {report && (
                <section aria-label={t("Finance summary")} className="finance-summary">
                  <article className="student-card"><span>{t("Invoices")}</span><strong>{report.invoice_count}</strong></article>
                  <article className="student-card"><span>{t("Billed")}</span><strong>{formatMoney(report.billed_minor)}</strong></article>
                  <article className="student-card"><span>{t("Settled")}</span><strong>{formatMoney(report.settled_minor)}</strong></article>
                  <article className="student-card"><span>{t("Outstanding")}</span><strong>{formatMoney(report.outstanding_minor)}</strong></article>
                  <article className="student-card"><span>{t("Collected today")}</span><strong>{formatMoney(report.collections.today_minor)}</strong></article>
                  <article className="student-card"><span>{t("Collected this month")}</span><strong>{formatMoney(report.collections.month_minor)}</strong></article>
                  <article className="student-card"><span>{t("Collected this year")}</span><strong>{formatMoney(report.collections.year_minor)}</strong></article>
                  <article className="student-card"><span>{t("Overdue")}</span><strong>{report.overdue}</strong></article>
                  <article className="student-card"><span>{t("Pending review")}</span><strong>{report.pending_payments + report.pending_refunds}</strong></article>
                </section>
              )}

              <section className="student-card">
                <div className="section-heading">
                  <div><h2>{t("Accounting ledger")}</h2><p>{ledgerAccounts.length} {t("account(s)")}</p></div>
                  <a className="button-secondary" href={`/api/ems/finance/ledger-export.csv?institution_id=${institutionId}`} target="_blank" rel="noreferrer">{t("Export ledger CSV")}</a>
                </div>
                <div className="student-table-wrap">
                  <table className="student-table">
                    <thead><tr><th>{t("Account")}</th><th>{t("Type")}</th><th>{t("Reference")}</th><th>{t("Balance")}</th><th>{t("Status")}</th></tr></thead>
                    <tbody>
                      {ledgerAccounts.map((account) => (
                        <tr key={account.public_id}>
                          <td>{account.name}</td>
                          <td>{translateMessage(account.account_type)}</td>
                          <td>{account.reference || "-"}</td>
                          <td>{formatMoney(account.balance_minor)}</td>
                          <td>{account.is_active ? t("Active") : t("Inactive")}</td>
                        </tr>
                      ))}
                      {ledgerAccounts.length === 0 && <tr><td colSpan={5}>{t("No ledger accounts yet.")}</td></tr>}
                    </tbody>
                  </table>
                </div>
              </section>

              {canWrite && (
                <section className="finance-grid">
                  <form
                    className="student-card form-grid"
                    onSubmit={(event) => void submit(event, async (data) => {
                      await requestJson("finance/accounts", {
                        method: "POST",
                        body: {
                          account_type: data.get("account_type"),
                          name: data.get("name"),
                          reference: data.get("reference") || null,
                        },
                      }, institutionId);
                      setNotice("Ledger account created.");
                    })}
                  >
                    <h2>{t("Create ledger account")}</h2>
                    <label>{t("Account type")}<select name="account_type" required>
                      <option value="cash">{t("Cash")}</option>
                      <option value="bank">{t("Bank")}</option>
                      <option value="income">{t("Income")}</option>
                      <option value="expense">{t("Expense")}</option>
                      <option value="equity">{t("Equity")}</option>
                    </select></label>
                    <label>{t("Name")}<input name="name" maxLength={160} required /></label>
                    <label>{t("Reference")}<input name="reference" maxLength={120} /></label>
                    <button className="field-wide" disabled={busy} type="submit">{t("Create account")}</button>
                  </form>

                  <form
                    className="student-card form-grid"
                    onSubmit={(event) => void submit(event, async (data) => {
                      await requestJson("finance/transactions", {
                        method: "POST",
                        body: {
                          transaction_type: data.get("transaction_type"),
                          account_public_id: data.get("account_public_id"),
                          counterpart_account_public_id: data.get("counterpart_account_public_id"),
                          amount_minor: toMinorUnits(data.get("amount")),
                          occurred_on: data.get("occurred_on"),
                          reference: data.get("reference") || null,
                          description: data.get("description") || null,
                        },
                      }, institutionId);
                      setNotice("Ledger entry posted.");
                    })}
                  >
                    <h2>{t("Post income or expense")}</h2>
                    <label>{t("Type")}<select name="transaction_type" required>
                      <option value="income">{t("Income")}</option>
                      <option value="expense">{t("Expense")}</option>
                      <option value="opening_balance">{t("Opening balance")}</option>
                    </select></label>
                    <label>{t("Cash/bank account")}<select name="account_public_id" required>
                      {ledgerAccounts.filter((account) => account.is_active && ["cash", "bank"].includes(account.account_type)).map((account) => (
                        <option key={account.public_id} value={account.public_id}>{account.name}</option>
                      ))}
                    </select></label>
                    <label>{t("Counterpart account")}<select name="counterpart_account_public_id" required>
                      {ledgerAccounts.filter((account) => account.is_active).map((account) => (
                        <option key={account.public_id} value={account.public_id}>{account.name}</option>
                      ))}
                    </select></label>
                    <label>{t("Amount")}<input name="amount" type="number" min="0.01" step="0.01" required /></label>
                    <label>{t("Date")}<input name="occurred_on" type="date" defaultValue={localToday()} required /></label>
                    <label>{t("Reference")}<input name="reference" maxLength={120} /></label>
                    <label className="field-wide">{t("Description")}<textarea name="description" maxLength={500} rows={2} /></label>
                    <button className="field-wide" disabled={busy} type="submit">{t("Post entry")}</button>
                  </form>

                  <form
                    className="student-card form-grid"
                    onSubmit={(event) => void submit(event, async (data) => {
                      await requestJson("finance/transfers", {
                        method: "POST",
                        body: {
                          from_account_public_id: data.get("from_account_public_id"),
                          to_account_public_id: data.get("to_account_public_id"),
                          amount_minor: toMinorUnits(data.get("amount")),
                          occurred_on: data.get("occurred_on"),
                          reference: data.get("reference") || null,
                          description: data.get("description") || null,
                        },
                      }, institutionId);
                      setNotice("Account transfer posted.");
                    })}
                  >
                    <h2>{t("Transfer between accounts")}</h2>
                    <label>{t("From")}<select name="from_account_public_id" required>
                      {ledgerAccounts.filter((account) => account.is_active && ["cash", "bank"].includes(account.account_type)).map((account) => (
                        <option key={account.public_id} value={account.public_id}>{account.name}</option>
                      ))}
                    </select></label>
                    <label>{t("To")}<select name="to_account_public_id" required>
                      {ledgerAccounts.filter((account) => account.is_active && ["cash", "bank"].includes(account.account_type)).map((account) => (
                        <option key={account.public_id} value={account.public_id}>{account.name}</option>
                      ))}
                    </select></label>
                    <label>{t("Amount")}<input name="amount" type="number" min="0.01" step="0.01" required /></label>
                    <label>{t("Date")}<input name="occurred_on" type="date" defaultValue={localToday()} required /></label>
                    <label>{t("Reference")}<input name="reference" maxLength={120} /></label>
                    <label className="field-wide">{t("Description")}<textarea name="description" maxLength={500} rows={2} /></label>
                    <button className="field-wide" disabled={busy} type="submit">{t("Post transfer")}</button>
                  </form>
                </section>
              )}

              <section className="student-card">
                <div className="section-heading">
                  <div><h2>{t("Ledger transactions")}</h2><p>{ledgerTransactions.length} {t("posted transaction(s)")}</p></div>
                </div>
                <div className="student-table-wrap">
                  <table className="student-table">
                    <thead><tr><th>{t("Date")}</th><th>{t("Type")}</th><th>{t("Reference")}</th><th>{t("Amount")}</th><th>{t("Description")}</th></tr></thead>
                    <tbody>
                      {ledgerTransactions.map((transaction) => (
                        <tr key={transaction.public_id}>
                          <td>{formatDate(transaction.occurred_on)}</td>
                          <td>{translateMessage(transaction.transaction_type)}</td>
                          <td>{transaction.reference || "-"}</td>
                          <td>{formatMoney(transaction.amount_minor)}</td>
                          <td>{transaction.description || "-"}</td>
                        </tr>
                      ))}
                      {ledgerTransactions.length === 0 && <tr><td colSpan={5}>{t("No posted ledger transactions.")}</td></tr>}
                    </tbody>
                  </table>
                </div>
              </section>

              {ledgerReport.length > 0 && (
                <section className="student-card">
                  <h2>{t("Monthly accounting summary")}</h2>
                  <div className="student-table-wrap">
                    <table className="student-table">
                      <thead><tr><th>{t("Period")}</th><th>{t("Income")}</th><th>{t("Expense")}</th><th>{t("Net")}</th><th>{t("Transactions")}</th></tr></thead>
                      <tbody>
                        {ledgerReport.map((period) => (
                          <tr key={period.period}>
                            <td>{period.period}</td>
                            <td>{formatMoney(period.income_minor)}</td>
                            <td>{formatMoney(period.expense_minor)}</td>
                            <td>{formatMoney(period.net_minor)}</td>
                            <td>{period.transaction_count}</td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                </section>
              )}

              {canWrite && (
                <section className="finance-grid">
                  <form
                    key={editingCategoryId || "new-fee-category"}
                    className="student-card form-grid"
                    onSubmit={(event) => void submit(event, async (data) => {
                      const payload = {
                        name: data.get("name"),
                        frequency: data.get("frequency"),
                        amount_minor: toMinorUnits(data.get("amount")),
                        due_day: Number(data.get("due_day")),
                        grace_days: Number(data.get("grace_days")),
                        late_fee_minor: toOptionalMinorUnits(data.get("late_fee")),
                        description: data.get("description") || null,
                      };
                      if (editingCategoryId) {
                        await requestJson(
                          `finance/categories/${editingCategoryId}`,
                          { method: "PATCH", body: payload },
                          institutionId,
                        );
                        setNotice("Fee category updated.");
                      } else {
                        await requestJson("finance/categories", { method: "POST", body: payload }, institutionId);
                        setNotice("Fee category created.");
                      }
                      setEditingCategoryId("");
                    })}
                  >
                    <h2 className="field-wide">{editingCategory ? t("Edit fee category") : t("Create fee category")}</h2>
                    <label>{t("Category name")}{" "}<input
                        defaultValue={editingCategory?.name ?? ""}
                        list="fee-category-presets"
                        maxLength={160}
                        name="name"
                        required
                      />
                      <datalist id="fee-category-presets">
                        {["Tuition", "Admission", "Examination", "Registration", "Transport"].map((item) => (
                          <option key={item} value={item} />
                        ))}
                      </datalist>
                    </label>
                    <label>{t("Billing frequency")}{" "}<select defaultValue={editingCategory?.frequency ?? "monthly"} name="frequency">
                        <option value="monthly">{t("Monthly")}</option>
                        <option value="one_off">{t("One-off")}</option>
                      </select>
                    </label>
                    <label>{t("Amount (BDT)")}{" "}<input
                        defaultValue={editingCategory ? (editingCategory.amount_minor / 100).toFixed(2) : ""}
                        min="0.01"
                        name="amount"
                        required
                        step="0.01"
                        type="number"
                      />
                    </label>
                    <label>{t("Due day")}{" "}<input defaultValue={editingCategory?.due_day ?? 10} max="31" min="1" name="due_day" required type="number" />
                    </label>
                    <label>{t("Grace period (days)")}{" "}<input defaultValue={editingCategory?.grace_days ?? 0} max="365" min="0" name="grace_days" required type="number" />
                    </label>
                    <label>{t("One-time late fee (BDT)")}{" "}<input
                        defaultValue={editingCategory ? (editingCategory.late_fee_minor / 100).toFixed(2) : ""}
                        min="0"
                        name="late_fee"
                        step="0.01"
                        type="number"
                      />
                    </label>
                    <label className="field-wide">{t("Description")}{" "}<textarea defaultValue={editingCategory?.description ?? ""} maxLength={5000} name="description" rows={2} />
                    </label>
                    <button className="field-wide" disabled={busy} type="submit">
                      {editingCategory ? t("Save category changes") : t("Save category")}
                    </button>
                    {editingCategory && (
                      <button
                        className="field-wide button-secondary"
                        onClick={() => setEditingCategoryId("")}
                        type="button"
                      >
                        {t("Cancel editing")}{" "}</button>
                    )}
                  </form>

                  {canManageMembers && (
                    <form
                      className="student-card form-grid"
                      onSubmit={(event) => void submit(event, async (data) => {
                        const response = await requestJson<ApiEnvelope<{ user: { email: string } }>>(
                          "institution/finance-approvers",
                          { method: "POST", body: { email: data.get("email") } },
                          institutionId,
                        );
                        setNotice(`Accountant access assigned to ${response.data.user.email}.`);
                      })}
                    >
                      <h2 className="field-wide">{t("Assign a finance approver")}</h2>
                      <p className="field-wide">
                        {t("Assigns the least-privilege Accountant role to an existing active EMS account. The new member signs in with their own credentials.")}{" "}</p>
                      <label className="field-wide">{t("Existing account email")}{" "}<input autoComplete="email" name="email" required type="email" />
                      </label>
                      <button className="field-wide" disabled={busy} type="submit">{t("Assign Accountant role")}</button>
                    </form>
                  )}

                  <form
                    className="student-card form-grid"
                    onSubmit={(event) => void submit(event, async (data) => {
                      await requestJson("finance/assignments", {
                        method: "POST",
                        body: {
                          category_public_id: data.get("category_public_id"),
                          academic_year_public_id: data.get("academic_year_public_id") || null,
                          starts_on: data.get("starts_on"),
                          amount_minor: data.get("override_amount")
                            ? toMinorUnits(data.get("override_amount"))
                            : null,
                          ...(data.get("target_type") === "class"
                            ? { class_public_id: data.get("class_public_id") }
                            : { student_public_id: data.get("student_public_id") }),
                        },
                      }, institutionId);
                      setNotice("Fee assignment created.");
                    })}
                  >
                    <h2 className="field-wide">{t("Assign a fee to a student or class")}</h2>
                    <label>{t("Fee category")}{" "}<select name="category_public_id" required>
                        <option value="">{t("Select category")}</option>
                        {categories.filter((item) => item.is_active).map((item) => (
                          <option key={item.public_id} value={item.public_id}>{item.name} · {item.frequency}</option>
                        ))}
                      </select>
                    </label>
                    <label>{t("Academic year")}{" "}<select name="academic_year_public_id">
                        <option value="">{t("All matching active years")}</option>
                        {academicYears.filter((year) => ["planned", "active"].includes(year.status)).map((year) => (
                          <option key={year.public_id} value={year.public_id}>{year.name}</option>
                        ))}
                      </select>
                    </label>
                    <label>{t("Assignment target")}{" "}<select
                        name="target_type"
                        onChange={(event) => setAssignmentTarget(event.target.value as "student" | "class")}
                        value={assignmentTarget}
                      >
                        <option value="student">{t("Student")}</option>
                        <option value="class">{t("Class")}</option>
                      </select>
                    </label>
                    {assignmentTarget === "student" ? (
                      <label>{t("Student")}{" "}<select name="student_public_id" required>
                          <option value="">{t("Select student")}</option>
                          {students.map((student) => (
                            <option key={student.public_id} value={student.public_id}>
                              {student.student_number} · {student.full_name}
                            </option>
                          ))}
                        </select>
                      </label>
                    ) : (
                      <label>{t("Class")}{" "}<select name="class_public_id" required>
                          <option value="">{t("Select class")}</option>
                          {classes.map((item) => <option key={item.public_id} value={item.public_id}>{item.name}</option>)}
                        </select>
                      </label>
                    )}
                    <label>{t("Starts on")}<input defaultValue={localToday()} name="starts_on" required type="date" /></label>
                    <label>{t("Override amount (BDT)")}<input min="0.01" name="override_amount" step="0.01" type="number" /></label>
                    <button className="field-wide" disabled={busy || categories.length === 0 || students.length === 0} type="submit">
                      {t("Save assignment")}{" "}</button>
                  </form>

                  <form
                    className="student-card form-grid"
                    onSubmit={(event) => void submit(event, async (data) => {
                      const response = await requestJson<ApiEnvelope<{ created: number }>>(
                        "finance/assignments/bulk",
                        {
                          method: "POST",
                          body: {
                            category_public_id: data.get("category_public_id"),
                            academic_year_public_id: data.get("academic_year_public_id") || null,
                            student_public_ids: data.getAll("student_public_ids").filter(
                              (value): value is string => typeof value === "string" && value.length > 0,
                            ),
                            starts_on: data.get("starts_on"),
                            amount_minor: data.get("override_amount")
                              ? toMinorUnits(data.get("override_amount"))
                              : null,
                          },
                        },
                        institutionId,
                      );
                      setNotice(`Bulk fee assignments created: ${response.data.created}.`);
                    })}
                  >
                    <h2 className="field-wide">{t("Assign a fee to multiple students")}</h2>
                    <label>{t("Fee category")}{" "}<select name="category_public_id" required>
                        <option value="">{t("Select category")}</option>
                        {categories.filter((item) => item.is_active).map((item) => (
                          <option key={item.public_id} value={item.public_id}>{item.name}</option>
                        ))}
                      </select>
                    </label>
                    <label>{t("Academic year")}{" "}<select name="academic_year_public_id">
                        <option value="">{t("All matching active years")}</option>
                        {academicYears.filter((year) => ["planned", "active"].includes(year.status)).map((year) => (
                          <option key={year.public_id} value={year.public_id}>{year.name}</option>
                        ))}
                      </select>
                    </label>
                    <label className="field-wide">{t("Students")}{" "}<select multiple name="student_public_ids" required size={6}>
                        {students.map((student) => (
                          <option key={student.public_id} value={student.public_id}>
                            {student.student_number} · {student.full_name}
                          </option>
                        ))}
                      </select>
                    </label>
                    <label>{t("Starts on")}<input defaultValue={localToday()} name="starts_on" required type="date" /></label>
                    <label>{t("Override amount (BDT)")}<input min="0.01" name="override_amount" step="0.01" type="number" /></label>
                    <button className="field-wide" disabled={busy || students.length === 0} type="submit">
                      {t("Create assignments atomically")}{" "}</button>
                  </form>

                  <form
                    className="student-card form-grid"
                    onSubmit={(event) => void submit(event, async () => {
                      const response = await requestJson<ApiEnvelope<{ created: number; existing: number }>>(
                        "finance/invoices/generate-monthly",
                        { method: "POST", body: { period } },
                        institutionId,
                      );
                      setNotice(`Invoices created: ${response.data.created}; already issued: ${response.data.existing}.`);
                    })}
                  >
                    <h2 className="field-wide">{t("Generate monthly invoices")}</h2>
                    <label>{t("Billing month")}<input onChange={(event) => setPeriod(event.target.value)} required type="month" value={period} /></label>
                    <button disabled={busy} type="submit">{t("Generate invoices")}</button>
                  </form>

                  <form
                    className="student-card form-grid"
                    onSubmit={(event) => void submit(event, async (data) => {
                      const invoicePublicId = String(data.get("invoice_public_id") ?? "");
                      const body: Record<string, unknown> = {
                        student_public_id: data.get("student_public_id"),
                        amount_minor: toMinorUnits(data.get("amount")),
                        method: data.get("method"),
                        reference: data.get("reference") || null,
                        payment_date: data.get("payment_date"),
                        idempotency_key: crypto.randomUUID(),
                      };
                      if (invoicePublicId) body.invoice_public_ids = [invoicePublicId];
                      await requestJson("finance/payments", { method: "POST", body }, institutionId);
                      setNotice("Payment submitted for independent verification.");
                    })}
                  >
                    <h2 className="field-wide">{t("Record a manual payment")}</h2>
                    <label>{t("Student")}{" "}<select
                        name="student_public_id"
                        onChange={(event) => setPaymentStudentId(event.target.value)}
                        required
                        value={paymentStudentId}
                      >
                        <option value="">{t("Select student")}</option>
                        {students.map((student) => (
                          <option key={student.public_id} value={student.public_id}>
                            {student.student_number} · {student.full_name}
                          </option>
                        ))}
                      </select>
                    </label>
                    <label>{t("Invoice priority")}{" "}<select name="invoice_public_id">
                        <option value="">{t("Oldest due balances first")}</option>
                        {(invoices?.data ?? []).filter((item) => (
                          item.status !== "paid"
                          && item.status !== "void"
                          && (!paymentStudentId || item.student_public_id === paymentStudentId)
                        )).map((item) => (
                          <option key={item.public_id} value={item.public_id}>
                            {item.student_number} · {item.invoice_number} · {formatMoney(item.total_minor - item.settled_minor)}
                          </option>
                        ))}
                      </select>
                    </label>
                    <label>{t("Amount (BDT)")}<input min="0.01" name="amount" required step="0.01" type="number" /></label>
                    <label>{t("Payment method")}{" "}<select name="method"><option value="cash">{t("Cash")}</option><option value="bank_transfer">{t("Bank transfer")}</option><option value="other">{t("Other")}</option></select>
                    </label>
                    <label>{t("Payment date")}<input defaultValue={localToday()} name="payment_date" required type="date" /></label>
                    <label>{t("Reference")}<input maxLength={120} name="reference" /></label>
                    <button className="field-wide" disabled={busy || students.length === 0} type="submit">{t("Submit for verification")}</button>
                  </form>

                  <form
                    className="student-card form-grid"
                    onSubmit={(event) => void submit(event, async (data) => {
                      await requestJson(`finance/payments/${data.get("payment_public_id")}/refunds`, {
                        method: "POST",
                        body: {
                          amount_minor: toMinorUnits(data.get("amount")),
                          reason: data.get("reason"),
                        },
                      }, institutionId);
                      setNotice("Refund request submitted for independent approval.");
                    })}
                  >
                    <h2 className="field-wide">{t("Request a refund")}</h2>
                    <label>{t("Verified payment")}{" "}<select name="payment_public_id" required>
                        <option value="">{t("Select payment")}</option>
                        {(payments?.data ?? []).filter((item) => ["verified", "partially_refunded"].includes(item.status)).map((item) => (
                          <option key={item.public_id} value={item.public_id}>
                            {item.student_number} · {formatMoney(item.amount_minor)} · {translateMessage(item.status)}
                          </option>
                        ))}
                      </select>
                    </label>
                    <label>{t("Amount (BDT)")}<input min="0.01" name="amount" required step="0.01" type="number" /></label>
                    <label className="field-wide">{t("Reason")}<textarea maxLength={500} name="reason" required rows={2} /></label>
                    <button className="field-wide" disabled={busy} type="submit">{t("Submit refund request")}</button>
                  </form>

                  <form
                    className="student-card form-grid"
                    onSubmit={(event) => void submit(event, async (data) => {
                      const body: Record<string, unknown> = {
                        type: data.get("type"),
                        reason: data.get("reason"),
                      };
                      if (data.get("type") === "deadline_extension") body.new_due_date = data.get("new_due_date");
                      else body.amount_minor = toMinorUnits(data.get("amount"));
                      await requestJson(`finance/invoices/${data.get("invoice_public_id")}/adjustments`, {
                        method: "POST",
                        body,
                      }, institutionId);
                      setNotice("Invoice adjustment submitted for independent review.");
                    })}
                  >
                    <h2 className="field-wide">{t("Adjust an invoice")}</h2>
                    <label>{t("Invoice")}{" "}<select name="invoice_public_id" required>
                        <option value="">{t("Select invoice")}</option>
                        {(invoices?.data ?? []).filter((item) => item.status !== "void").map((item) => (
                          <option key={item.public_id} value={item.public_id}>
                            {item.invoice_number} · {item.student_number} · {formatMoney(item.total_minor)}
                          </option>
                        ))}
                      </select>
                    </label>
                    <label>{t("Adjustment type")}{" "}<select name="type">
                        <option value="discount">{t("Discount")}</option>
                        <option value="waiver">{t("Waiver")}</option>
                        <option value="late_fee_waiver">{t("Late-fee waiver")}</option>
                        <option value="deadline_extension">{t("Extend due date")}</option>
                      </select>
                    </label>
                    <label>{t("Amount (BDT)")}<input min="0.01" name="amount" step="0.01" type="number" /></label>
                    <label>{t("New due date")}<input name="new_due_date" type="date" /></label>
                    <label className="field-wide">{t("Reason")}<textarea maxLength={500} name="reason" required rows={2} /></label>
                    <button className="field-wide" disabled={busy || !invoices?.data.length} type="submit">{t("Record adjustment")}</button>
                  </form>
                </section>
              )}

              <section className="student-card">
                <div className="section-heading">
                  <div><h2>{t("Fee categories")}</h2><p>{categories.length} {t("category(s)")}</p></div>
                </div>
                <div className="student-table-wrap">
                  <table className="student-table">
                    <thead><tr><th>{t("Category")}</th><th>{t("Frequency")}</th><th>{t("Amount")}</th><th>{t("Late fee")}</th><th>{t("Status")}</th><th>{t("Actions")}</th></tr></thead>
                    <tbody>
                      {categories.map((category) => (
                        <tr key={category.public_id}>
                          <td>{category.name}</td>
                          <td>{category.frequency}</td>
                          <td>{formatMoney(category.amount_minor)}</td>
                          <td>{formatMoney(category.late_fee_minor)}</td>
                          <td>{category.is_active ? t("Active") : t("Inactive")}</td>
                          <td>
                            <button
                              className="button-secondary"
                              disabled={busy}
                              onClick={() => setEditingCategoryId(category.public_id)}
                              type="button"
                            >
                              {t("Edit")}{" "}</button>{" "}
                            <button
                              className="button-secondary"
                              disabled={busy}
                              onClick={() => void toggleCategory(category)}
                              type="button"
                            >
                              {category.is_active ? t("Deactivate") : t("Activate")}
                            </button>
                          </td>
                        </tr>
                      ))}
                      {categories.length === 0 && <tr><td colSpan={6}>{t("No fee categories yet.")}</td></tr>}
                    </tbody>
                  </table>
                </div>
              </section>

              <section className="student-card">
                <div className="section-heading">
                  <div><h2>{t("Fee assignments")}</h2><p>{assignments.length} {t("assignment(s)")}</p></div>
                </div>
                <div className="student-table-wrap">
                  <table className="student-table">
                    <thead><tr><th>{t("Category")}</th><th>{t("Target")}</th><th>{t("Frequency")}</th><th>{t("Amount")}</th><th>{t("Starts")}</th><th>{t("Action")}</th></tr></thead>
                    <tbody>
                      {assignments.map((item) => (
                        <tr key={item.public_id}>
                          <td>{item.category_name}</td>
                          <td>{item.student_name ?? item.class_name ?? "—"}</td>
                          <td>{item.frequency}</td>
                          <td>{item.amount_minor === null ? t("Category amount") : formatMoney(item.amount_minor)}</td>
                          <td>{formatDate(item.starts_on)}</td>
                          <td>{item.frequency === "one_off" && (
                            <button className="button-secondary" disabled={busy} onClick={() => void requestJson(
                              `finance/assignments/${item.public_id}/issue`,
                              { method: "POST", body: {} },
                              institutionId,
                            ).then(() => loadData(1)).catch((reason: unknown) => setError(
                              reason instanceof Error ? reason.message : "Could not issue one-off invoice.",
                            ))} type="button">{t("Issue")}</button>
                          )}</td>
                        </tr>
                      ))}
                      {assignments.length === 0 && <tr><td colSpan={6}>{t("No fee assignments yet.")}</td></tr>}
                    </tbody>
                  </table>
                </div>
              </section>

              <section className="student-card">
                <div className="section-heading">
                  <div><h2>{t("Invoices")}</h2><p>{invoices?.total ?? 0} {t("invoice(s)")}</p></div>
                  <div className="pagination">
                    <button className="button-secondary" disabled={busy || invoicePage <= 1} onClick={() => void loadData(invoicePage - 1)} type="button">{t("Previous")}</button>
                    <span>{t("Page")}{" "}{formatNumber(invoices?.current_page ?? 1)} {t("of")}{" "}{formatNumber(invoices?.last_page ?? 1)}</span>
                    <button className="button-secondary" disabled={busy || invoicePage >= (invoices?.last_page ?? 1)} onClick={() => void loadData(invoicePage + 1)} type="button">{t("Next")}</button>
                  </div>
                </div>
                <form
                  className="form-grid"
                  onSubmit={(event) => {
                    event.preventDefault();
                    setInvoiceFilters(invoiceFilterDraft);
                  }}
                >
                  <label>{t("Issued from")}<input onChange={(event) => setInvoiceFilterDraft({ ...invoiceFilterDraft, from_date: event.target.value })} type="date" value={invoiceFilterDraft.from_date} /></label>
                  <label>{t("Issued through")}<input onChange={(event) => setInvoiceFilterDraft({ ...invoiceFilterDraft, to_date: event.target.value })} type="date" value={invoiceFilterDraft.to_date} /></label>
                  <label>{t("Academic year")}{" "}<select onChange={(event) => setInvoiceFilterDraft({ ...invoiceFilterDraft, academic_year_public_id: event.target.value })} value={invoiceFilterDraft.academic_year_public_id}>
                      <option value="">{t("All academic years")}</option>
                      {academicYears.map((year) => <option key={year.public_id} value={year.public_id}>{year.name}</option>)}
                    </select>
                  </label>
                  <label>{t("Class")}{" "}<select onChange={(event) => setInvoiceFilterDraft({ ...invoiceFilterDraft, class_public_id: event.target.value })} value={invoiceFilterDraft.class_public_id}>
                      <option value="">{t("All classes")}</option>
                      {classes.map((item) => <option key={item.public_id} value={item.public_id}>{item.name}</option>)}
                    </select>
                  </label>
                  <label>{t("Invoice status")}{" "}<select onChange={(event) => setInvoiceFilterDraft({ ...invoiceFilterDraft, status: event.target.value })} value={translateMessage(invoiceFilterDraft.status)}>
                      <option value="">{t("All statuses")}</option>
                      {["open", "partial", "paid", "overdue", "void"].map((status) => <option key={status} value={status}>{status}</option>)}
                    </select>
                  </label>
                  <label>{t("Billing period")}<input onChange={(event) => setInvoiceFilterDraft({ ...invoiceFilterDraft, period: event.target.value })} type="month" value={invoiceFilterDraft.period} /></label>
                  <div className="field-wide">
                    <button disabled={busy} type="submit">{t("Apply filters")}</button>{" "}
                    <button
                      className="button-secondary"
                      disabled={busy}
                      onClick={() => {
                        setInvoiceFilterDraft(emptyInvoiceFilters);
                        setInvoiceFilters(emptyInvoiceFilters);
                      }}
                      type="button"
                    >
                      {t("Clear filters")}{" "}</button>{" "}
                    <button className="button-secondary" disabled={busy} onClick={() => void downloadReport()} type="button">
                      {t("Export filtered report CSV")}{" "}</button>
                    <p>{t("Report totals and CSV use issue date, academic year, and class filters.")}</p>
                  </div>
                </form>
                <div className="student-table-wrap">
                  <table className="student-table">
                    <thead><tr><th>{t("Invoice")}</th><th>{t("Student")}</th><th>{t("Academic context")}</th><th>{t("Period")}</th><th>{t("Total")}</th><th>{t("Settled")}</th><th>{t("Due")}</th><th>{t("Status")}</th><th>{t("Details")}</th></tr></thead>
                    <tbody>
                      {(invoices?.data ?? []).map((item) => (
                        <tr key={item.public_id}>
                          <td>{item.invoice_number}<br />{item.category_name}</td>
                          <td>{item.student_number} · {item.student_name}</td>
                          <td>{item.academic_year_name} · {item.class_name ?? "—"}</td>
                          <td>{item.billing_period}</td>
                          <td>{formatMoney(item.total_minor)}</td>
                          <td>{formatMoney(item.settled_minor)}</td>
                          <td>{formatDate(item.due_date)}</td>
                          <td>{translateMessage(item.status)}</td>
                          <td><button className="button-secondary" onClick={() => void showInvoice(item.public_id)} type="button">{t("View")}</button></td>
                        </tr>
                      ))}
                      {!invoices?.data.length && <tr><td colSpan={9}>{t("No invoices have been issued.")}</td></tr>}
                    </tbody>
                  </table>
                </div>
              </section>

              {invoiceDetails && (
                <section className="student-card">
                  <div className="section-heading">
                    <div><h2>{t("Invoice details ·")}{" "}{invoiceDetails.invoice.invoice_number}</h2><p>{translateMessage(invoiceDetails.invoice.status)}</p></div>
                    <button className="button-secondary" onClick={() => setInvoiceDetails(null)} type="button">{t("Close")}</button>
                  </div>
                  <h3>{t("Scholarships")}</h3>
                  <ul>{invoiceDetails.scholarships.map((item) => <li key={item.public_id}>{item.name} · {formatMoney(item.amount_minor)}</li>)}</ul>
                  <h3>{t("Payment allocations and reversals")}</h3>
                  <ul>{invoiceDetails.allocations.map((item, index) => (
                    <li key={`${item.payment_public_id}-${index}`}>
                      {translateMessage(item.allocation_type)} · {formatMoney(Math.abs(item.amount_minor))} · {translateMessage(item.payment_status)} · {formatDate(item.payment_date)}
                    </li>
                  ))}</ul>
                  <h3>{t("Adjustments")}</h3>
                  <ul>{invoiceDetails.adjustments.map((item) => (
                    <li key={item.public_id}>
                      {item.adjustment_type} · {item.amount_minor === null ? item.new_due_date : formatMoney(item.amount_minor)}
                      {" · "}{translateMessage(item.status)} · {item.reason}
                      {item.status === "pending" && canWrite && (
                        <>
                          {" "}<button
                            className="button-secondary"
                            disabled={busy}
                            onClick={() => void decideAdjustment(item.public_id, "approve")}
                            type="button"
                          >
                            {t("Approve")}{" "}</button>{" "}
                          <button
                            className="button-secondary"
                            disabled={busy}
                            onClick={() => void decideAdjustment(item.public_id, "reject")}
                            type="button"
                          >
                            {t("Reject")}{" "}</button>
                        </>
                      )}
                    </li>
                  ))}</ul>
                </section>
              )}

              <section className="student-card">
                <h2>{t("Payments")}</h2>
                <div className="student-table-wrap">
                  <table className="student-table">
                    <thead><tr><th>{t("Student")}</th><th>{t("Amount")}</th><th>{t("Date")}</th><th>{t("Method")}</th><th>{t("Status")}</th><th>{t("Action")}</th></tr></thead>
                    <tbody>
                      {(payments?.data ?? []).map((item) => (
                        <tr key={item.public_id}>
                          <td>{item.student_number} · {item.student_name}</td>
                          <td>{formatMoney(item.amount_minor)}</td>
                          <td>{formatDate(item.payment_date)}</td>
                          <td>{item.method}</td>
                          <td>{translateMessage(item.status)}</td>
                          <td>{item.status === "pending" && (
                            <>
                              <button disabled={busy || !canWrite} onClick={() => void verifyPayment(item.public_id)} type="button">{t("Verify")}</button>{" "}
                              <button className="button-secondary" disabled={busy || !canWrite} onClick={() => void rejectPayment(item.public_id)} type="button">{t("Reject")}</button>
                            </>
                          )}</td>
                        </tr>
                      ))}
                      {!payments?.data.length && <tr><td colSpan={6}>{t("No payments recorded.")}</td></tr>}
                    </tbody>
                  </table>
                </div>
              </section>

              <section className="student-card">
                <h2>{t("Refund requests")}</h2>
                <div className="student-table-wrap">
                  <table className="student-table">
                    <thead><tr><th>{t("Student")}</th><th>{t("Amount")}</th><th>{t("Reason")}</th><th>{t("Status")}</th><th>{t("Action")}</th></tr></thead>
                    <tbody>
                      {(refunds?.data ?? []).map((item) => (
                        <tr key={item.public_id}>
                          <td>{item.student_number} · {item.student_name}</td>
                          <td>{formatMoney(item.amount_minor)}</td>
                          <td>{item.reason}</td>
                          <td>{translateMessage(item.status)}</td>
                          <td>{item.status === "pending" && (
                            <>
                              <button disabled={busy || !canWrite} onClick={() => void approveRefund(item.public_id)} type="button">{t("Approve")}</button>{" "}
                              <button className="button-secondary" disabled={busy || !canWrite} onClick={() => void rejectRefund(item.public_id)} type="button">{t("Reject")}</button>
                            </>
                          )}</td>
                        </tr>
                      ))}
                      {!refunds?.data.length && <tr><td colSpan={5}>{t("No refund requests.")}</td></tr>}
                    </tbody>
                  </table>
                </div>
              </section>

              <section className="student-card">
                <h2>{t("Receipts")}</h2>
                <div className="student-table-wrap">
                  <table className="student-table">
                    <thead><tr><th>{t("Receipt")}</th><th>{t("Student")}</th><th>{t("Amount")}</th><th>{t("Issued")}</th><th>{t("Status")}</th><th>{t("Actions")}</th></tr></thead>
                    <tbody>
                      {(receipts?.data ?? []).map((item) => (
                        <tr key={item.public_id}>
                          <td>{item.receipt_number}</td>
                          <td>{item.student_number} · {item.snapshot.student_name ?? item.student_name}</td>
                          <td>{formatMoney(item.amount_minor)}</td>
                          <td>{formatDate(item.issued_at)}</td>
                          <td>{translateMessage(item.status)}</td>
                          <td>
                            <button className="button-secondary" onClick={() => void showReceipt(item.public_id)} type="button">{t("Details")}</button>{" "}
                            <button className="button-secondary" disabled={busy} onClick={() => void downloadReceipt(item.public_id, item.receipt_number)} type="button">{t("Download PDF")}</button>
                          </td>
                        </tr>
                      ))}
                      {!receipts?.data.length && <tr><td colSpan={6}>{t("No receipts have been issued.")}</td></tr>}
                    </tbody>
                  </table>
                </div>
              </section>

              {receiptDetails && (
                <section className="student-card">
                  <div className="section-heading">
                    <div><h2>{t("Receipt details ·")}{" "}{receiptDetails.receipt_number}</h2><p>{translateMessage(receiptDetails.status)}</p></div>
                    <button className="button-secondary" onClick={() => setReceiptDetails(null)} type="button">{t("Close")}</button>
                  </div>
                  <p>{receiptDetails.snapshot.institution_name}</p>
                  <p>{receiptDetails.snapshot.receipt_title_en} · {receiptDetails.snapshot.receipt_title_bn}</p>
                  <p>{receiptDetails.snapshot.student_number} · {receiptDetails.snapshot.student_name}</p>
                  <p>{translateMessage(receiptDetails.snapshot.payment_method ?? "")} · {formatDate(receiptDetails.snapshot.payment_date)} · {formatMoney(receiptDetails.amount_minor)}</p>
                  <h3>{t("Invoice allocations")}</h3>
                  <ul>{(receiptDetails.snapshot.allocations ?? []).map((item, index) => (
                    <li key={`${item.invoice_number}-${index}`}>
                      {item.invoice_number} · {item.category_name} · {item.academic_year_name ?? "—"}
                      {" · "}{item.class_name ?? "—"} · {formatMoney(item.amount_minor ?? 0)}
                    </li>
                  ))}</ul>
                  {receiptDetails.cancellation_reason && <p>{t("Cancellation reason:")}{" "}{receiptDetails.cancellation_reason}</p>}
                </section>
              )}
            </>
          )}
        </>
      )}
    </main>
  );
}
