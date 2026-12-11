import { NextRequest, NextResponse } from "next/server";

const accessCookie = "ems_access_token";
const allowedRoots = new Set([
  "academic-classes",
  "academic-calendar",
  "academic-class-levels",
  "academic-departments",
  "academic-groups",
  "academic-years",
  "academic-reports",
  "academic-sessions",
  "academic-shifts",
  "academic-subjects",
  "academic-structure",
  "attendance",
  "classroom",
  "auth",
  "certificates",
  "employees",
  "examinations",
  "finance",
  "hostel",
  "hostels",
  "institution",
  "institution-settings",
  "institution/settings",
  "institution/dashboard",
  "institution/logo",
  "inventory",
  "library",
  "notices",
  "platform",
  "students",
  "student-transfers",
  "support",
  "transport",
]);

interface RouteContext {
  params: Promise<{ segments: string[] }>;
}

function apiBaseUrl(): string {
  const configured =
    process.env.EMS_API_INTERNAL_URL ?? "http://127.0.0.1:8000/api/v1";
  return configured.replace(/\/$/, "");
}

async function proxy(request: NextRequest, context: RouteContext) {
  const { segments } = await context.params;
  if (
    segments.length === 0 ||
    !allowedRoots.has(segments[0]) ||
    segments.some((segment) => segment === "." || segment === "..")
  ) {
    return NextResponse.json({ message: "API route not found." }, { status: 404 });
  }

  if (segments[0] === "auth" && segments.join("/") !== "auth/me") {
    return NextResponse.json({ message: "API route not found." }, { status: 404 });
  }
  if (
    segments[0] === "institution" &&
    ![
      "institution",
      "institution/members",
      "institution/permissions",
      "institution/roles",
      "institution/branches-calendar",
      "institution/branches",
      "institution/academic-calendar",
      "institution/dashboard",
      "institution/finance-approvers",
      "institution/settings",
    ].includes(segments.join("/")) &&
    !/^institution\/members\/[^/]+\/roles$/.test(segments.join("/")) &&
    !/^institution\/roles\/[^/]+$/.test(segments.join("/"))
  ) {
    return NextResponse.json({ message: "API route not found." }, { status: 404 });
  }

  const token = request.cookies.get(accessCookie)?.value;
  if (!token) {
    return NextResponse.json({ message: "Unauthenticated." }, { status: 401 });
  }

  const path = segments.map((segment) => encodeURIComponent(segment)).join("/");
  const searchParams = new URLSearchParams(request.nextUrl.searchParams);
  const tenantFromQuery = searchParams.get("institution_id");
  searchParams.delete("institution_id");
  const query = searchParams.toString();
  const target = `${apiBaseUrl()}/${path}${query ? `?${query}` : ""}`;
  const headers = new Headers({
    Accept: request.headers.get("accept") ?? "application/json",
    Authorization: `Bearer ${token}`,
  });
  const locale = request.cookies.get("ems_locale")?.value;
  if (locale === "en" || locale === "bn") {
    headers.set("Accept-Language", locale);
  }
  const institutionId = request.headers.get("x-institution-id") ?? tenantFromQuery;
  if (institutionId) {
    headers.set("X-Institution-ID", institutionId);
  }

  const contentType = request.headers.get("content-type");
  if (contentType) {
    headers.set("Content-Type", contentType);
  }

  let upstream: Response;
  try {
    upstream = await fetch(target, {
      method: request.method,
      headers,
      body:
        request.method === "GET" || request.method === "HEAD"
          ? undefined
          : await request.arrayBuffer(),
      cache: "no-store",
    });
  } catch (error) {
    console.error("EMS API proxy request failed.", error);
    return NextResponse.json(
      { message: "The EMS API is unavailable. Please try again." },
      { status: 502 },
    );
  }

  const responseHeaders = new Headers();
  for (const name of [
    "cache-control",
    "content-disposition",
    "content-type",
    "x-content-type-options",
  ]) {
    const value = upstream.headers.get(name);
    if (value) {
      responseHeaders.set(name, value);
    }
  }

  return new Response(upstream.body, {
    status: upstream.status,
    headers: responseHeaders,
  });
}

export const GET = proxy;
export const POST = proxy;
export const PUT = proxy;
export const PATCH = proxy;
