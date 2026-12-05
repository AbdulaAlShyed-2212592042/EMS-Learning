import 'dart:async';
import 'dart:convert';
import 'dart:io';

class ApiHealthResult {
  const ApiHealthResult({
    required this.status,
    required this.statusCode,
    required this.checks,
    this.error,
  });

  final String status;
  final int? statusCode;
  final Map<String, String> checks;
  final String? error;
}

class ApiHealthClient {
  ApiHealthClient({
    String baseUrl = const String.fromEnvironment(
      'EMS_API_BASE_URL',
      defaultValue: 'http://10.0.2.2:8000/api/v1',
    ),
  }) : _readinessUri = Uri.parse(
          '${baseUrl.replaceFirst(RegExp(r'/$'), '')}/health/ready',
        );

  final Uri _readinessUri;

  Future<ApiHealthResult> check() async {
    final client = HttpClient()
      ..connectionTimeout = const Duration(seconds: 5);

    try {
      final request = await client.getUrl(_readinessUri);
      final response = await request.close().timeout(
            const Duration(seconds: 5),
          );
      final body = await response.transform(utf8.decoder).join().timeout(
            const Duration(seconds: 5),
          );
      final decoded = jsonDecode(body);

      if (decoded is! Map<String, dynamic>) {
        throw const FormatException('Unexpected API readiness response.');
      }

      final rawChecks = decoded['checks'];
      final checks = <String, String>{};
      if (rawChecks is Map<String, dynamic>) {
        for (final entry in rawChecks.entries) {
          checks[entry.key] = entry.value.toString();
        }
      }

      return ApiHealthResult(
        status: decoded['status']?.toString() ?? 'unknown',
        statusCode: response.statusCode,
        checks: checks,
      );
    } on IOException catch (error) {
      return ApiHealthResult(
        status: 'unavailable',
        statusCode: null,
        checks: const {},
        error: error.toString(),
      );
    } on TimeoutException {
      return const ApiHealthResult(
        status: 'unavailable',
        statusCode: null,
        checks: {},
        error: 'The API request timed out.',
      );
    } on FormatException catch (error) {
      return ApiHealthResult(
        status: 'unavailable',
        statusCode: null,
        checks: const {},
        error: error.message,
      );
    } finally {
      client.close(force: true);
    }
  }
}
