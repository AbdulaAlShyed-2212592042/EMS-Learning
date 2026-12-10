import 'package:flutter/material.dart';

import 'api_health_client.dart';
import 'ems_api_client.dart';
import 'secure_session.dart';

typedef HealthCheck = Future<ApiHealthResult> Function();

class MobileShell extends StatefulWidget {
  const MobileShell({
    super.key,
    required this.loadHealth,
    required this.apiClient,
    required this.secureSession,
    required this.locale,
    required this.onLocaleChanged,
    this.localeError,
  });

  final HealthCheck loadHealth;
  final EmsApiClient apiClient;
  final SecureSession secureSession;
  final Locale locale;
  final ValueChanged<String?> onLocaleChanged;
  final String? localeError;

  @override
  State<MobileShell> createState() => _MobileShellState();
}

class _MobileShellState extends State<MobileShell> {
  late final Future<ApiHealthResult> _health;
  final _emailController = TextEditingController();
  final _passwordController = TextEditingController();

  String? _token;
  EmsUser? _user;
  EmsMembership? _membership;
  bool _busy = false;
  String? _error;
  List<dynamic> _notices = const [];
  List<dynamic> _routines = const [];
  List<dynamic> _results = const [];
  List<dynamic> _attendance = const [];
  List<dynamic> _fees = const [];

  @override
  void initState() {
    super.initState();
    _health = widget.loadHealth();
    _restoreSession();
  }

  @override
  void dispose() {
    _emailController.dispose();
    _passwordController.dispose();
    super.dispose();
  }

  String _text(String english) {
    if (widget.locale.languageCode != 'bn') return english;
    const copies = <String, String>{
      'EMS': 'EMS',
      'API ready': 'API প্রস্তুত',
      'API unavailable': 'API অনুপলব্ধ',
      'Checking API readiness...': 'API প্রস্তুতি পরীক্ষা করা হচ্ছে...',
      'API readiness could not be determined.':
          'API প্রস্তুতি নির্ধারণ করা যায়নি।',
      'Sign in': 'সাইন ইন',
      'Email address': 'ইমেইল ঠিকানা',
      'Password': 'পাসওয়ার্ড',
      'Sign out': 'সাইন আউট',
      'Dashboard': 'ড্যাশবোর্ড',
      'Teacher': 'শিক্ষক',
      'Student': 'শিক্ষার্থী',
      'Parent': 'অভিভাবক',
      'Notices': 'নোটিশ',
      'Routines': 'রুটিন',
      'Attendance': 'উপস্থিতি',
      'No attendance records available.': 'কোনো উপস্থিতির তথ্য নেই।',
      'Present': 'উপস্থিত',
      'Absent': 'অনুপস্থিত',
      'Late': 'বিলম্বিত',
      'present': 'উপস্থিত',
      'absent': 'অনুপস্থিত',
      'late': 'বিলম্বিত',
      'Roll': 'রোল',
      'Results': 'ফলাফল',
      'No published results available.': 'কোনো প্রকাশিত ফলাফল নেই।',
      'Fees & receipts': 'ফি ও রসিদ',
      'Outstanding balance': 'বকেয়া',
      'No fee records available.': 'ফি সংক্রান্ত কোনো তথ্য নেই।',
      'Invoice': 'চালান',
      'Receipt': 'রসিদ',
      'Pass': 'উত্তীর্ণ',
      'Fail': 'অনুত্তীর্ণ',
      'Total': 'মোট',
      'Grade': 'গ্রেড',
      'GPA': 'জিপিএ',
      'Institution': 'প্রতিষ্ঠান',
      'Loading...': 'লোড হচ্ছে...',
      'No notices available.': 'কোনো নোটিশ নেই।',
      'No routines available.': 'কোনো রুটিন নেই।',
      'Role-aware mobile view': 'ভূমিকা-ভিত্তিক মোবাইল দৃশ্য',
      'database': 'ডেটাবেস',
      'redis': 'রেডিস',
      'ok': 'চালু',
      'unavailable': 'অনুপলব্ধ',
    };
    return copies[english] ?? english;
  }

  Future<void> _restoreSession() async {
    try {
      final token = await widget.secureSession.readToken();
      final institutionId = await widget.secureSession.readInstitutionId();
      if (token == null || institutionId == null) return;
      final user = await widget.apiClient.me(token: token);
      final matching = user.memberships
          .where((item) => item.institutionId == institutionId)
          .toList();
      final membership = matching.isNotEmpty ? matching.first : null;
      if (!mounted) return;
      setState(() {
        _token = token;
        _user = user;
        _membership =
            membership ??
            (user.memberships.isNotEmpty ? user.memberships.first : null);
      });
      if (_membership != null) {
        await _loadRoleData();
      }
    } catch (_) {
      await widget.secureSession.clear();
    }
  }

  Future<void> _signIn() async {
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final token = await widget.apiClient.login(
        email: _emailController.text.trim(),
        password: _passwordController.text,
      );
      final user = await widget.apiClient.me(token: token);
      final matching = user.memberships
          .where(
            (item) =>
                item.institutionName.isNotEmpty &&
                item.institutionId.isNotEmpty,
          )
          .toList();
      final membership = matching.isNotEmpty ? matching.first : null;
      if (membership == null) {
        throw const EmsApiException(
          'No active institution membership is available.',
        );
      }
      await widget.secureSession.save(
        token: token,
        institutionId: membership.institutionId,
      );
      if (!mounted) return;
      setState(() {
        _token = token;
        _user = user;
        _membership = membership;
      });
      await _loadRoleData();
    } on EmsApiException catch (error) {
      if (!mounted) return;
      setState(() => _error = error.message);
    } catch (_) {
      if (!mounted) return;
      setState(() => _error = 'Sign-in failed. Check your connection.');
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _signOut() async {
    if (_token != null) {
      try {
        await widget.apiClient.logout(token: _token!);
      } catch (_) {}
    }
    await widget.secureSession.clear();
    if (!mounted) return;
    setState(() {
      _token = null;
      _user = null;
      _membership = null;
      _notices = const [];
      _routines = const [];
      _results = const [];
      _attendance = const [];
      _fees = const [];
    });
  }

  Future<void> _loadRoleData() async {
    final token = _token;
    final membership = _membership;
    if (token == null || membership == null) return;
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final notices = await widget.apiClient.getList(
        token: token,
        institutionId: membership.institutionId,
        path: 'notices/feed',
      );
      List<dynamic> routines = const [];
      if (membership.roles.contains('teacher') ||
          membership.roles.contains('institution_admin')) {
        routines = await widget.apiClient.getList(
          token: token,
          institutionId: membership.institutionId,
          path: 'classroom/routines',
        );
      } else if (membership.roles.contains('student')) {
        routines = await widget.apiClient.getList(
          token: token,
          institutionId: membership.institutionId,
          path: 'classroom/routines',
        );
      }
      List<dynamic> results = const [];
      List<dynamic> attendance = const [];
      List<dynamic> fees = const [];
      if (membership.roles.contains('student') ||
          membership.roles.contains('parent')) {
        results = await widget.apiClient.getList(
          token: token,
          institutionId: membership.institutionId,
          path: 'results/me',
        );
        attendance = await widget.apiClient.getList(
          token: token,
          institutionId: membership.institutionId,
          path: 'attendance/me',
        );
        fees = await widget.apiClient.getList(
          token: token,
          institutionId: membership.institutionId,
          path: 'finance/me',
        );
      }
      if (!mounted) return;
      setState(() {
        _notices = notices;
        _routines = routines;
        _results = results;
        _attendance = attendance;
        _fees = fees;
      });
    } on EmsApiException catch (error) {
      if (!mounted) return;
      setState(() => _error = error.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  String _roleLabel() {
    final roles = _membership?.roles ?? const [];
    if (roles.contains('teacher')) return _text('Teacher');
    if (roles.contains('student')) return _text('Student');
    if (roles.contains('parent')) return _text('Parent');
    return _text('Role-aware mobile view');
  }

  String _formatAmount(dynamic minorUnits) {
    final amount = int.tryParse(minorUnits?.toString() ?? '') ?? 0;
    return '${amount < 0 ? '-' : ''}${(amount.abs() / 100).toStringAsFixed(2)}';
  }

  String _feeCurrency() {
    for (final record in _fees) {
      if (record is Map && record['currency'] != null) {
        return record['currency'].toString();
      }
    }
    return 'BDT';
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text(_text('EMS')),
        actions: [
          DropdownButton<String>(
            key: const Key('locale-selector'),
            value: widget.locale.languageCode,
            onChanged: widget.onLocaleChanged,
            underline: const SizedBox.shrink(),
            padding: const EdgeInsets.symmetric(horizontal: 8),
            items: const [
              DropdownMenuItem(value: 'en', child: Text('English')),
              DropdownMenuItem(value: 'bn', child: Text('বাংলা')),
            ],
          ),
          if (_user != null)
            IconButton(
              tooltip: _text('Sign out'),
              onPressed: _signOut,
              icon: const Icon(Icons.logout),
            ),
        ],
      ),
      body: SafeArea(
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(20),
          child: Center(
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 560),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  FutureBuilder<ApiHealthResult>(
                    future: _health,
                    builder: (context, snapshot) {
                      if (snapshot.connectionState == ConnectionState.waiting) {
                        return Card(
                          child: ListTile(
                            leading: const SizedBox(
                              width: 24,
                              height: 24,
                              child: CircularProgressIndicator(strokeWidth: 2),
                            ),
                            title: Text(_text('Checking API readiness...')),
                          ),
                        );
                      }
                      final result = snapshot.data;
                      if (result == null || result.error != null) {
                        return Card(
                          child: ListTile(
                            leading: const Icon(Icons.cloud_off),
                            title: Text(
                              result?.error ??
                                  _text(
                                    'API readiness could not be determined.',
                                  ),
                            ),
                          ),
                        );
                      }
                      return Card(
                        child: Column(
                          children: [
                            ListTile(
                              leading: const Icon(Icons.cloud_done),
                              title: Text(
                                result.status == 'ok'
                                    ? _text('API ready')
                                    : _text('API unavailable'),
                              ),
                            ),
                            for (final check in result.checks.entries)
                              ListTile(
                                contentPadding: const EdgeInsets.symmetric(
                                  horizontal: 16,
                                ),
                                title: Text(
                                  '${_text(check.key)}: ${_text(check.value)}',
                                ),
                              ),
                          ],
                        ),
                      );
                    },
                  ),
                  const SizedBox(height: 16),
                  if (widget.localeError != null)
                    Text(
                      widget.localeError!,
                      style: TextStyle(
                        color: Theme.of(context).colorScheme.error,
                      ),
                    ),
                  if (_user == null) _buildLogin(context),
                  if (_user != null) _buildDashboard(context),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }

  Widget _buildLogin(BuildContext context) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Text(
              _text('Sign in'),
              style: Theme.of(context).textTheme.titleLarge,
            ),
            const SizedBox(height: 12),
            TextField(
              controller: _emailController,
              keyboardType: TextInputType.emailAddress,
              decoration: InputDecoration(labelText: _text('Email address')),
            ),
            const SizedBox(height: 12),
            TextField(
              controller: _passwordController,
              obscureText: true,
              decoration: InputDecoration(labelText: _text('Password')),
            ),
            if (_error != null) ...[
              const SizedBox(height: 12),
              Text(
                _error!,
                style: TextStyle(color: Theme.of(context).colorScheme.error),
              ),
            ],
            const SizedBox(height: 16),
            FilledButton(
              onPressed: _busy ? null : _signIn,
              child: Text(_busy ? _text('Loading...') : _text('Sign in')),
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildDashboard(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Card(
          child: ListTile(
            leading: const Icon(Icons.person),
            title: Text(_user!.name),
            subtitle: Text(
              '${_roleLabel()} · ${_membership?.institutionName ?? ""}',
            ),
          ),
        ),
        if (_error != null)
          Card(
            child: Padding(
              padding: const EdgeInsets.all(12),
              child: Text(
                _error!,
                style: TextStyle(color: Theme.of(context).colorScheme.error),
              ),
            ),
          ),
        if (_membership?.roles.contains('student') == true ||
            _membership?.roles.contains('parent') == true)
          Card(
            child: Padding(
              padding: const EdgeInsets.all(12),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text(
                    _text('Results'),
                    style: Theme.of(context).textTheme.titleMedium,
                  ),
                  if (_results.isEmpty)
                    Padding(
                      padding: const EdgeInsets.only(top: 8),
                      child: Text(_text('No published results available.')),
                    )
                  else
                    for (final result in _results)
                      if (result is Map)
                        ExpansionTile(
                          tilePadding: EdgeInsets.zero,
                          title: Text(
                            result['examination'] is Map
                                ? (result['examination']['name']?.toString() ??
                                      'Examination')
                                : 'Examination',
                          ),
                          subtitle: Text(
                            '${_text('Total')}: ${result['total_obtained'] ?? 0}/${result['total_full_marks'] ?? 0} · '
                            '${_text('Grade')}: ${result['overall_grade'] ?? '-'} · '
                            '${_text('GPA')}: ${result['gpa'] ?? '-'}',
                          ),
                          children: [
                            for (final subject
                                in (result['subjects'] is List
                                    ? result['subjects'] as List
                                    : const <dynamic>[]))
                              if (subject is Map)
                                ListTile(
                                  dense: true,
                                  title: Text(
                                    subject['subject']?.toString() ?? '',
                                  ),
                                  subtitle: Text(
                                    '${subject['marks_obtained'] ?? '-'} / ${subject['full_marks'] ?? '-'} · '
                                    '${subject['letter_grade'] ?? subject['result_status'] ?? ''}',
                                  ),
                                ),
                          ],
                        ),
                ],
              ),
            ),
          ),
        if (_membership?.roles.contains('student') == true ||
            _membership?.roles.contains('parent') == true)
          Card(
            child: Padding(
              padding: const EdgeInsets.all(12),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text(
                    _text('Attendance'),
                    style: Theme.of(context).textTheme.titleMedium,
                  ),
                  if (_attendance.isEmpty)
                    Padding(
                      padding: const EdgeInsets.only(top: 8),
                      child: Text(_text('No attendance records available.')),
                    )
                  else
                    for (final record in _attendance)
                      if (record is Map)
                        ListTile(
                          contentPadding: EdgeInsets.zero,
                          title: Text(
                            '${record['date'] ?? ''} · ${record['student'] is Map ? record['student']['name'] ?? '' : ''}',
                          ),
                          subtitle: Text(
                            '${_text(record['status']?.toString() ?? '')} · '
                            '${record['class'] ?? ''}${record['section'] == null ? '' : ' / ${record['section']}'}'
                            ' · ${_text('Roll')}: ${record['roll_number'] ?? ''}',
                          ),
                        ),
                ],
              ),
            ),
          ),
        if (_membership?.roles.contains('student') == true ||
            _membership?.roles.contains('parent') == true)
          Card(
            child: Padding(
              padding: const EdgeInsets.all(12),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text(
                    _text('Fees & receipts'),
                    style: Theme.of(context).textTheme.titleMedium,
                  ),
                  Text(
                    '${_text('Outstanding balance')}: ${_feeCurrency()} ${_formatAmount(_fees.fold<int>(0, (total, item) {
                      if (item is! Map || item['type'] != 'invoice') return total;
                      return total + (int.tryParse(item['balance_minor']?.toString() ?? '') ?? 0);
                    }))}',
                  ),
                  if (_fees.isEmpty)
                    Padding(
                      padding: const EdgeInsets.only(top: 8),
                      child: Text(_text('No fee records available.')),
                    )
                  else
                    for (final record in _fees)
                      if (record is Map)
                        ListTile(
                          contentPadding: EdgeInsets.zero,
                          title: Text(
                            '${_text(record['type'] == 'receipt' ? 'Receipt' : 'Invoice')}: ${record['title'] ?? ''}',
                          ),
                          subtitle: Text(
                            '${record['subtitle'] ?? ''} · ${record['date'] ?? ''} · ${record['status'] ?? ''}',
                          ),
                          trailing: Text(
                            '${record['currency'] ?? 'BDT'} ${_formatAmount(record['amount_minor'])}',
                          ),
                        ),
                ],
              ),
            ),
          ),
        Card(
          child: Padding(
            padding: const EdgeInsets.all(12),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(
                  _text('Notices'),
                  style: Theme.of(context).textTheme.titleMedium,
                ),
                if (_busy)
                  const Padding(
                    padding: EdgeInsets.all(12),
                    child: CircularProgressIndicator(),
                  )
                else if (_notices.isEmpty)
                  Padding(
                    padding: const EdgeInsets.only(top: 8),
                    child: Text(_text('No notices available.')),
                  )
                else
                  for (final notice in _notices.take(10))
                    ListTile(
                      contentPadding: EdgeInsets.zero,
                      title: Text(
                        (notice is Map ? notice['title']?.toString() : null) ??
                            'Notice',
                      ),
                      subtitle: Text(
                        (notice is Map ? notice['body']?.toString() : null) ??
                            '',
                      ),
                    ),
              ],
            ),
          ),
        ),
        Card(
          child: Padding(
            padding: const EdgeInsets.all(12),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(
                  _text('Routines'),
                  style: Theme.of(context).textTheme.titleMedium,
                ),
                if (_routines.isEmpty)
                  Padding(
                    padding: const EdgeInsets.only(top: 8),
                    child: Text(_text('No routines available.')),
                  )
                else
                  for (final routine in _routines.take(10))
                    ListTile(
                      contentPadding: EdgeInsets.zero,
                      title: Text(
                        (routine is Map
                                ? routine['title']?.toString()
                                : null) ??
                            'Routine',
                      ),
                      subtitle: Text(
                        (routine is Map
                                ? routine['starts_at']?.toString() ??
                                      routine['day']?.toString()
                                : null) ??
                            '',
                      ),
                    ),
              ],
            ),
          ),
        ),
      ],
    );
  }
}
