import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'src/api_health_client.dart';
import 'src/ems_api_client.dart';
import 'src/secure_session.dart';
import 'src/mobile_shell.dart';

typedef HealthCheck = Future<ApiHealthResult> Function();
typedef LocaleSaver = Future<void> Function(String languageCode);

const _localePreferenceKey = 'ems_locale';

const _bengaliCopies = <String, String>{
  'API readiness could not be determined.': 'API প্রস্তুতি নির্ধারণ করা যায়নি।',
  'API ready': 'API প্রস্তুত',
  'API unavailable': 'API অনুপলব্ধ',
  'Checking API readiness...': 'API প্রস্তুতি পরীক্ষা করা হচ্ছে...',
  'database': 'ডেটাবেস',
  'ok': 'চালু',
  'redis': 'রেডিস',
  'unavailable': 'অনুপলব্ধ',
};

String _localized(Locale locale, String english) {
  return locale.languageCode == 'bn' ? _bengaliCopies[english] ?? english : english;
}

Future<String> loadPreferredLocale() async {
  final preferences = await SharedPreferences.getInstance();
  return preferences.getString(_localePreferenceKey) == 'bn' ? 'bn' : 'en';
}

Future<void> savePreferredLocale(String languageCode) async {
  final preferences = await SharedPreferences.getInstance();
  await preferences.setString(_localePreferenceKey, languageCode);
}

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  final languageCode = await loadPreferredLocale();
  runApp(EmsApp(initialLanguageCode: languageCode));
}

class EmsApp extends StatefulWidget {
  const EmsApp({
    super.key,
    this.loadHealth,
    this.initialLanguageCode = 'en',
    this.saveLocale,
    this.apiClient,
    this.secureSession,
  });

  final HealthCheck? loadHealth;
  final String initialLanguageCode;
  final LocaleSaver? saveLocale;
  final EmsApiClient? apiClient;
  final SecureSession? secureSession;

  @override
  State<EmsApp> createState() => _EmsAppState();
}

class _EmsAppState extends State<EmsApp> {
  late Locale _locale;
  String? _localeError;

  @override
  void initState() {
    super.initState();
    _locale = Locale(widget.initialLanguageCode == 'bn' ? 'bn' : 'en');
  }

  Future<void> _changeLocale(String? languageCode) async {
    final supportedLanguage = switch (languageCode) {
      'en' => 'en',
      'bn' => 'bn',
      _ => null,
    };
    if (supportedLanguage == null) return;

    try {
      await (widget.saveLocale ?? savePreferredLocale)(supportedLanguage);
      if (!mounted) return;
      setState(() {
        _locale = Locale(supportedLanguage);
        _localeError = null;
      });
    } catch (error) {
      if (!mounted) return;
      setState(() {
        _localeError = 'Language preference could not be saved: $error';
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: _localized(_locale, 'Education Management System'),
      locale: _locale,
      supportedLocales: const [Locale('en'), Locale('bn')],
      localizationsDelegates: const [
        GlobalMaterialLocalizations.delegate,
        GlobalWidgetsLocalizations.delegate,
        GlobalCupertinoLocalizations.delegate,
      ],
      theme: ThemeData(
        colorScheme: ColorScheme.fromSeed(seedColor: const Color(0xFF176B52)),
        useMaterial3: true,
      ),
      home: MobileShell(
        loadHealth: widget.loadHealth ?? ApiHealthClient().check,
        apiClient: widget.apiClient ?? EmsApiClient(),
        secureSession: widget.secureSession ?? SecureSession(),
        locale: _locale,
        localeError: _localeError,
        onLocaleChanged: _changeLocale,
      ),
    );
  }
}

class ReadinessPage extends StatefulWidget {
  const ReadinessPage({
    super.key,
    required this.loadHealth,
    required this.locale,
    required this.onLocaleChanged,
    this.localeError,
  });

  final HealthCheck loadHealth;
  final Locale locale;
  final ValueChanged<String?> onLocaleChanged;
  final String? localeError;

  @override
  State<ReadinessPage> createState() => _ReadinessPageState();
}

class _ReadinessPageState extends State<ReadinessPage> {
  late final Future<ApiHealthResult> _health;

  @override
  void initState() {
    super.initState();
    _health = widget.loadHealth();
  }

  String _text(String english) => _localized(widget.locale, english);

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
            items: const [
              DropdownMenuItem(value: 'en', child: Text('English')),
              DropdownMenuItem(value: 'bn', child: Text('বাংলা')),
            ],
          ),
        ],
      ),
      body: Center(
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 520),
          child: Padding(
            padding: const EdgeInsets.all(24),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                if (widget.localeError != null)
                  Text(
                    widget.localeError!,
                    style: TextStyle(color: Theme.of(context).colorScheme.error),
                  ),
                FutureBuilder<ApiHealthResult>(
                  future: _health,
                  builder: (context, snapshot) {
                    if (snapshot.connectionState == ConnectionState.waiting) {
                      return Column(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          const CircularProgressIndicator(),
                          const SizedBox(height: 16),
                          Text(_text('Checking API readiness...')),
                        ],
                      );
                    }

                    if (!snapshot.hasData) {
                      return Text(
                        _text('API readiness could not be determined.'),
                        textAlign: TextAlign.center,
                      );
                    }

                    final result = snapshot.data!;
                    if (result.error != null) {
                      return Text(
                        '${_text('API unavailable')}: ${result.error}',
                        textAlign: TextAlign.center,
                      );
                    }

                    return Column(
                      mainAxisSize: MainAxisSize.min,
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        Text(
                          result.status == 'ok'
                              ? _text('API ready')
                              : '${_text('API unavailable')} (HTTP ${result.statusCode})',
                          style: Theme.of(context).textTheme.titleLarge,
                          textAlign: TextAlign.center,
                        ),
                        const SizedBox(height: 16),
                        for (final check in result.checks.entries)
                          ListTile(
                            contentPadding: EdgeInsets.zero,
                            title: Text(
                              '${_text(check.key)}: ${_text(check.value)}',
                            ),
                          ),
                      ],
                    );
                  },
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
