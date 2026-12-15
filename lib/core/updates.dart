import 'dart:convert';
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;
import 'package:ota_update/ota_update.dart';
import 'package:url_launcher/url_launcher.dart';

import '../shared/ui.dart';
import 'device.dart';
import 'theme.dart';

/// Where the published APK's details are: `version.json` next to the APK in /downloads.
const updateManifestUrl = 'https://scharge.sharet.africa/downloads/version.json';

/// In-app updates (owner, 15 Dec 2026). On start the app reads `version.json` beside the published APK (version,
/// build, notes, sha256, file). Only when that is newer than this build does it show the update screen; "Update now"
/// downloads the APK inside the app, checks its sha256 and opens Android's installer (one tap on Install). "Later"
/// hides it until the next start. It waits for [ready] (after the splash). Any failure (offline, bad JSON) leaves the
/// app as it is: the update is never in the way. The child stays mounted underneath, so "Later" loses nothing.
class UpdateGate extends StatefulWidget {
  const UpdateGate({super.key, required this.ready, required this.child});
  final bool ready;
  final Widget child;
  @override
  State<UpdateGate> createState() => _UpdateGateState();
}

class _UpdateGateState extends State<UpdateGate> {
  Map<String, dynamic>? _offer;

  @override
  void initState() {
    super.initState();
    // widget tests have no server to ask
    if (!Platform.environment.containsKey('FLUTTER_TEST')) _check();
  }

  Future<void> _check() async {
    try {
      final r = await http
          .get(Uri.parse('$updateManifestUrl?t=${DateTime.now().millisecondsSinceEpoch ~/ 1000}'))
          .timeout(const Duration(seconds: 8));
      if (r.statusCode != 200) return;
      final d = jsonDecode(r.body);
      if (d is! Map<String, dynamic> || d['file'] is! String) return;
      if (isNewer(offeredVersion(d), Device.appVersion) && mounted) setState(() => _offer = d);
    } catch (_) {}
  }

  @override
  Widget build(BuildContext context) {
    final show = _offer != null && widget.ready;
    return Stack(children: [
      Positioned.fill(child: Offstage(offstage: show, child: TickerMode(enabled: !show, child: widget.child))),
      if (show) Positioned.fill(child: UpdateScreen(offer: _offer!, onLater: () => setState(() => _offer = null))),
    ]);
  }
}

/// "1.4.1+7" from {"version":"1.4.1","build":7}; just the version when there is no build.
String offeredVersion(Map<String, dynamic> d) {
  final v = '${d['version'] ?? ''}'.trim();
  final b = '${d['build'] ?? ''}'.trim();
  return b.isEmpty ? v : '$v+$b';
}

/// True when [server] is a higher version than [installed] ("1.4.1" > "1.4.0"; a "+build" counts when both have one).
bool isNewer(String server, String installed) {
  List<int> parts(String v) => v.split(RegExp(r'[.+]')).map((p) => int.tryParse(p.replaceAll(RegExp(r'\D'), '')) ?? 0).toList();
  final a = parts(server), b = parts(installed);
  final n = (server.contains('+') && installed.contains('+')) ? 4 : 3;
  for (var i = 0; i < n; i++) {
    final x = i < a.length ? a[i] : 0, y = i < b.length ? b[i] : 0;
    if (x != y) return x > y;
  }
  return false;
}

class UpdateScreen extends StatefulWidget {
  const UpdateScreen({super.key, required this.offer, required this.onLater});
  final Map<String, dynamic> offer;
  final VoidCallback onLater;
  @override
  State<UpdateScreen> createState() => _UpdateScreenState();
}

class _UpdateScreenState extends State<UpdateScreen> {
  double? _progress;
  String? _error;
  bool _installing = false;

  void _fail(String message) => setState(() {
        _progress = null;
        _error = message;
      });

  void _update() {
    setState(() {
      _progress = 0;
      _error = null;
      _installing = false;
    });
    try {
      final sha = '${widget.offer['sha256'] ?? ''}'.trim();
      OtaUpdate()
          .execute(
        '${widget.offer['file']}',
        destinationFilename: 'scharge-${widget.offer['version']}.apk',
        sha256checksum: sha.isEmpty ? null : sha,
      )
          .listen((e) {
        if (!mounted) return;
        switch (e.status) {
          case OtaStatus.DOWNLOADING:
            setState(() => _progress = (double.tryParse(e.value ?? '') ?? 0) / 100);
          case OtaStatus.INSTALLING:
          case OtaStatus.INSTALLATION_DONE:
            setState(() {
              _progress = 1;
              _installing = true;
            });
          case OtaStatus.ALREADY_RUNNING_ERROR:
            break;
          case OtaStatus.PERMISSION_NOT_GRANTED_ERROR:
            _fail('Allow scharge to install apps (Android asks once), then tap Update now again.');
          case OtaStatus.CHECKSUM_ERROR:
            _fail('The download was not complete. Tap Update now to try again.');
          default:
            _fail('The update could not finish. Try again, or download it from the website.');
        }
      }, onError: (_) {
        if (mounted) _fail('The update could not finish. Try again, or download it from the website.');
      });
    } catch (_) {
      _fail('The update could not start. Download it from the website instead.');
    }
  }

  @override
  Widget build(BuildContext context) {
    final busy = _progress != null && _error == null;
    final notes = '${widget.offer['notes'] ?? ''}'.trim();
    final download = '${widget.offer['download'] ?? ''}'.trim();
    return Scaffold(
      body: SafeArea(
        child: ListView(padding: const EdgeInsets.fromLTRB(16, 40, 16, 24), children: [
          const Center(child: BrandLogo(width: 120)),
          const SizedBox(height: 28),
          Text('Update available', style: Sc.title(22)),
          const SizedBox(height: 6),
          Text('Version ${widget.offer['version']} is ready. You have ${Device.appVersion.split('+').first}.',
              style: Sc.body(15, color: Sc.muted)),
          if (notes.isNotEmpty) ...[
            const SizedBox(height: 16),
            Tile(
              filled: true,
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text("What's new", style: Sc.body(14, weight: 600)),
                const SizedBox(height: 6),
                Text(notes, style: Sc.body(14)),
              ]),
            ),
          ],
          const SizedBox(height: 24),
          if (busy) ...[
            LinearProgressIndicator(value: _installing ? null : _progress, color: Sc.brand, backgroundColor: Sc.blush2),
            const SizedBox(height: 8),
            Text(_installing ? 'Opening the installer… tap Install.' : 'Downloading ${((_progress ?? 0) * 100).round()}%',
                style: Sc.body(13, color: Sc.muted)),
            const SizedBox(height: 16),
          ],
          if (_error != null) ...[Notice('Not updated yet', _error!, alert: true), const SizedBox(height: 8)],
          FilledButton(
            onPressed: busy && !_installing ? null : _update,
            child: Text(busy && !_installing ? 'Downloading…' : (_installing ? 'Install' : 'Update now')),
          ),
          const SizedBox(height: 8),
          TextButton(onPressed: widget.onLater, child: const Text('Later')),
          if (_error != null && download.isNotEmpty)
            TextButton(
              onPressed: () => launchUrl(Uri.parse(download), mode: LaunchMode.externalApplication),
              child: Text('Download from the website', style: Sc.body(14, color: Sc.muted)),
            ),
        ]),
      ),
    );
  }
}
