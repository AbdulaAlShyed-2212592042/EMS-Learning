import 'package:flutter_secure_storage/flutter_secure_storage.dart';

class SecureSession {
  SecureSession([FlutterSecureStorage? storage])
      : _storage = storage ??
            const FlutterSecureStorage(
              aOptions: AndroidOptions(encryptedSharedPreferences: true),
            );

  final FlutterSecureStorage _storage;

  static const _tokenKey = 'ems_access_token';
  static const _institutionKey = 'ems_institution_id';

  Future<void> save({
    required String token,
    required String institutionId,
  }) async {
    await _storage.write(key: _tokenKey, value: token);
    await _storage.write(key: _institutionKey, value: institutionId);
  }

  Future<String?> readToken() => _storage.read(key: _tokenKey);

  Future<String?> readInstitutionId() =>
      _storage.read(key: _institutionKey);

  Future<void> clear() async {
    await _storage.delete(key: _tokenKey);
    await _storage.delete(key: _institutionKey);
  }
}
