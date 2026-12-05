import 'package:ems_mobile/main.dart';
import 'package:ems_mobile/src/api_health_client.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';

void main() {
  test('loads and saves the supported language preference', () async {
    SharedPreferences.setMockInitialValues({});

    expect(await loadPreferredLocale(), 'en');
    await savePreferredLocale('bn');
    expect(await loadPreferredLocale(), 'bn');
  });

  testWidgets('renders readiness returned by the API client', (tester) async {
    await tester.pumpWidget(
      EmsApp(
        loadHealth: () async => const ApiHealthResult(
          status: 'ok',
          statusCode: 200,
          checks: {'database': 'ok', 'redis': 'ok'},
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('API ready'), findsOneWidget);
    expect(find.text('database: ok'), findsOneWidget);
    expect(find.text('redis: ok'), findsOneWidget);
  });

  testWidgets('switches to Bengali and saves the language preference', (tester) async {
    String? savedLocale;

    await tester.pumpWidget(
      EmsApp(
        initialLanguageCode: 'en',
        saveLocale: (languageCode) async {
          savedLocale = languageCode;
        },
        loadHealth: () async => const ApiHealthResult(
          status: 'ok',
          statusCode: 200,
          checks: {'database': 'ok', 'redis': 'ok'},
        ),
      ),
    );
    await tester.pumpAndSettle();

    await tester.tap(find.byKey(const Key('locale-selector')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('বাংলা').last);
    await tester.pumpAndSettle();

    expect(savedLocale, 'bn');
    expect(find.text('API প্রস্তুত'), findsOneWidget);
    expect(find.text('ডেটাবেস: চালু'), findsOneWidget);
  });
}
