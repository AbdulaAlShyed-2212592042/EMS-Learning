import 'package:flutter/material.dart';

import 'src/api_health_client.dart';

typedef HealthCheck = Future<ApiHealthResult> Function();

void main() {
  runApp(const EmsApp());
}

class EmsApp extends StatelessWidget {
  const EmsApp({super.key, this.loadHealth});

  final HealthCheck? loadHealth;

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'EMS',
      theme: ThemeData(
        colorScheme: ColorScheme.fromSeed(seedColor: const Color(0xFF176B52)),
        useMaterial3: true,
      ),
      home: ReadinessPage(loadHealth: loadHealth ?? ApiHealthClient().check),
    );
  }
}

class ReadinessPage extends StatefulWidget {
  const ReadinessPage({super.key, required this.loadHealth});

  final HealthCheck loadHealth;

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

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('EMS')),
      body: Center(
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 520),
          child: Padding(
            padding: const EdgeInsets.all(24),
            child: FutureBuilder<ApiHealthResult>(
              future: _health,
              builder: (context, snapshot) {
                if (snapshot.connectionState == ConnectionState.waiting) {
                  return const Column(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      CircularProgressIndicator(),
                      SizedBox(height: 16),
                      Text('Checking API readiness...'),
                    ],
                  );
                }

                if (!snapshot.hasData) {
                  return const Text(
                    'API readiness could not be determined.',
                    textAlign: TextAlign.center,
                  );
                }

                final result = snapshot.data!;
                if (result.error != null) {
                  return Text(
                    'API unavailable: ${result.error}',
                    textAlign: TextAlign.center,
                  );
                }

                return Column(
                  mainAxisSize: MainAxisSize.min,
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Text(
                      result.status == 'ok'
                          ? 'API ready'
                          : 'API unavailable (HTTP ${result.statusCode})',
                      style: Theme.of(context).textTheme.titleLarge,
                      textAlign: TextAlign.center,
                    ),
                    const SizedBox(height: 16),
                    for (final check in result.checks.entries)
                      ListTile(
                        contentPadding: EdgeInsets.zero,
                        title: Text('${check.key}: ${check.value}'),
                      ),
                  ],
                );
              },
            ),
          ),
        ),
      ),
    );
  }
}
