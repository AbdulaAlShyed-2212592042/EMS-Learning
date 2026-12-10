# EMS Android client foundation

The Flutter app connects to the Laravel API, restores a protected Android session, selects an active institution membership, and shows role-aware teacher/student/parent dashboards.

Implemented mobile surfaces:

- Sanctum login/logout and selected-institution context
- Android encrypted session storage for the bearer token and institution ID
- English/Bengali preference persistence
- API readiness, timeout, unavailable, and invalid-response states
- Teacher, Student, and Parent role-specific navigation context
- Notice feed and classroom routine reads for permitted roles

## Development

- Run widget tests and analysis with `docker compose --profile mobile run --rm mobile-check`.
- Build a debug APK with `docker compose --profile mobile run --rm mobile-check flutter build apk --debug`.
- The Android emulator API URL defaults to `http://10.0.2.2:8000/api/v1`. Override it with `--dart-define=EMS_API_BASE_URL=https://your-api-host/api/v1` for another environment.
- Android cleartext HTTP is enabled only in the debug manifest; release builds require HTTPS.

The native project currently uses Flutter's debug signing configuration. Production app signing, Android release policy, and supported-device requirements must be approved before distribution.
