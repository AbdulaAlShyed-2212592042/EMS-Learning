import HomeStatus from "./HomeStatus";

interface ReadinessResponse {
  status: string;
  checks: Record<string, string>;
}

interface ApiReadiness {
  httpStatus: number;
  body: ReadinessResponse;
}

export const dynamic = "force-dynamic";

async function getApiReadiness(): Promise<ApiReadiness | null> {
  const apiBaseUrl =
    process.env.EMS_API_INTERNAL_URL ?? "http://127.0.0.1:8000/api/v1";
  const endpoint = `${apiBaseUrl.replace(/\/$/, "")}/health/ready`;

  try {
    const response = await fetch(endpoint, { cache: "no-store" });
    const body = (await response.json()) as ReadinessResponse;

    return { httpStatus: response.status, body };
  } catch (error) {
    console.error("EMS API readiness request failed.", error);

    return null;
  }
}

export default async function Home() {
  const readiness = await getApiReadiness();
  return <HomeStatus readiness={readiness} />;
}
