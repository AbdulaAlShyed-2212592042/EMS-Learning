import 'package:ems_mobile/main.dart';
import 'package:ems_mobile/src/api_health_client.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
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
}
