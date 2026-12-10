import 'dart:async';
import 'dart:convert';
import 'dart:io';

class EmsApiException implements Exception {
  const EmsApiException(this.message, {this.statusCode});

  final String message;
  final int? statusCode;

  @override
  String toString() => message;
}

class EmsMembership {
  const EmsMembership({
    required this.institutionId,
    required this.institutionName,
    required this.roles,
  });

  final String institutionId;
  final String institutionName;
  final List<String> roles;

  factory EmsMembership.fromJson(Map<String, dynamic> json) {
    final institution = json['institution'] as Map<String, dynamic>? ?? {};
    final roles = json['roles'] is List
        ? (json['roles'] as List).map((role) => role.toString()).toList()
        : <String>[];
    return EmsMembership(
      institutionId: institution['id']?.toString() ?? '',
      institutionName: institution['name']?.toString() ?? '',
      roles: roles,
    );
  }
}

class EmsUser {
  const EmsUser({
    required this.name,
    required this.email,
    required this.memberships,
  });

  final String name;
  final String email;
  final List<EmsMembership> memberships;

  factory EmsUser.fromJson(Map<String, dynamic> json) {
    final memberships = json['memberships'] is List
        ? (json['memberships'] as List)
            .whereType<Map>()
            .map((membership) => EmsMembership.fromJson(
                  Map<String, dynamic>.from(membership),
                ))
            .toList()
        : <EmsMembership>[];
    return EmsUser(
      name: json['name']?.toString() ?? '',
      email: json['email']?.toString() ?? '',
      memberships: memberships,
    );
  }
}

class EmsApiClient {
  EmsApiClient({
    String baseUrl = const String.fromEnvironment(
      'EMS_API_BASE_URL',
      defaultValue: 'http://10.0.2.2:8000/api/v1',
    ),
  }) : _baseUrl = baseUrl.replaceFirst(RegExp(r'/$'), '');

  final String _baseUrl;

  Future<String> login({
    required String email,
    required String password,
  }) async {
    final decoded = await _request(
      '/auth/login',
      method: 'POST',
      body: {
        'email': email,
        'password': password,
        'device_name': 'ems-flutter-android',
      },
    );
    final data = decoded['data'] as Map<String, dynamic>? ?? {};
    final token = data['access_token']?.toString();
    if (token == null || token.isEmpty) {
      throw const EmsApiException('The API did not return an access token.');
    }
    return token;
  }

  Future<EmsUser> me({
    required String token,
  }) async {
    final decoded = await _request('/auth/me', token: token);
    final data = decoded['data'] as Map<String, dynamic>? ?? {};
    return EmsUser.fromJson(data);
  }

  Future<List<dynamic>> getList({
    required String token,
    required String institutionId,
    required String path,
  }) async {
    final decoded = await _request(
      '/$path',
      token: token,
      institutionId: institutionId,
    );
    final data = decoded['data'];
    if (data is List) return data;
    if (data is Map && data['data'] is List) {
      return data['data'] as List;
    }
    return <dynamic>[];
  }

  Future<void> logout({
    required String token,
  }) async {
    await _request('/auth/logout', method: 'POST', token: token);
  }

  Future<Map<String, dynamic>> _request(
    String path, {
    String method = 'GET',
    Map<String, dynamic>? body,
    String? token,
    String? institutionId,
  }) async {
    final client = HttpClient()
      ..connectionTimeout = const Duration(seconds: 8);
    try {
      final uri = Uri.parse('$_baseUrl$path');
      final request = await client.openUrl(method, uri).timeout(
            const Duration(seconds: 8),
          );
      request.headers.set(HttpHeaders.acceptHeader, 'application/json');
      if (token != null) {
        request.headers.set(HttpHeaders.authorizationHeader, 'Bearer $token');
      }
      if (institutionId != null) {
        request.headers.set('X-Institution-ID', institutionId);
      }
      if (body != null) {
        request.headers.set(HttpHeaders.contentTypeHeader, 'application/json');
        request.add(utf8.encode(jsonEncode(body)));
      }
      final response = await request.close().timeout(
            const Duration(seconds: 8),
          );
      final responseBody =
          await response.transform(utf8.decoder).join().timeout(
                const Duration(seconds: 8),
              );
      final decoded = responseBody.isEmpty
          ? <String, dynamic>{}
          : jsonDecode(responseBody) as Map<String, dynamic>;
      if (response.statusCode < 200 || response.statusCode >= 300) {
        final message = decoded['message']?.toString() ??
            'The request failed (${response.statusCode}).';
        throw EmsApiException(message, statusCode: response.statusCode);
      }
      return decoded;
    } on EmsApiException {
      rethrow;
    } on TimeoutException {
      throw const EmsApiException(
        'The API request timed out. Check your connection.',
      );
    } on SocketException {
      throw const EmsApiException(
        'The API is unavailable. Check your connection.',
      );
    } on FormatException {
      throw const EmsApiException('The API returned an invalid response.');
    } finally {
      client.close(force: true);
    }
  }
}
