import 'package:flutter/material.dart';

import '../core/session.dart';
import '../core/theme.dart';
import '../shared/ui.dart';
import 'crm_screens.dart';

// The sysadmin's two boards (server: App\Support\SysadminBoard, GET /board/bd and /board/ops), the same numbers as the
// web dashboard. Business Dev: what to do today to close businesses. OPS: the current state of every client's properties.

List<Map<String, dynamic>> _list(dynamic v) => (v as List? ?? const []).map((e) => Map<String, dynamic>.from(e as Map)).toList();

Widget _boardTitle(String text, String sub) => Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Text(sub, maxLines: 2, overflow: TextOverflow.ellipsis, style: Sc.body(9.5, color: Sc.muted)),
        Text(text, style: Sc.title(18)),
      ]),
    );

Widget _stat(String label, Object value, {bool hot = false}) => Tile(
      filled: hot,
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Text(label, maxLines: 1, overflow: TextOverflow.ellipsis, style: Sc.body(11, color: Sc.muted)),
        const SizedBox(height: 2),
        Text('$value', style: Sc.head(20)),
      ]),
    );

Widget _grid(List<Widget> tiles) => LayoutBuilder(builder: (context, c) {
      final w = (c.maxWidth - 8) / 2;
      return Wrap(spacing: 8, children: [for (final t in tiles) SizedBox(width: w, child: t)]);
    });

class BdBoardScreen extends StatelessWidget {
  const BdBoardScreen({super.key, required this.session});
  final Session session;

  void _open(BuildContext context, Map<String, dynamic> c) => Navigator.of(context).push(MaterialPageRoute(
      builder: (_) => ProspectScreen(session: session, id: (c['id'] as num).toInt(), name: '${c['name']}')));

  @override
  Widget build(BuildContext context) => Loader<Map<String, dynamic>>(
        load: () => session.api.get('/board/bd'),
        builder: (context, d, reload) {
          final stages = _list(d['stages']);
          final deals = _list(d['deals']);
          final replies = _list(d['replies']);
          final demos = _list(d['demos']);
          final onboarding = _list(d['onboarding']);
          final team = _list(d['team']);
          return ListView(padding: const EdgeInsets.fromLTRB(12, 8, 12, 24), children: [
            _boardTitle('Business Dev', 'Close businesses'),
            HeroCard(accent: true, children: [
              Text('REPLIES WAITING', style: Sc.body(12, color: Sc.onAccent.withValues(alpha: .85))),
              const SizedBox(height: 6),
              Text('${d['replies_waiting'] ?? 0}', style: Sc.head(24, color: Sc.onAccent)),
              Text('${d['won_month'] ?? 0} won this month · ${d['emails_today'] ?? 0} emails today', style: Sc.body(13, color: Sc.onAccent.withValues(alpha: .9))),
            ]),
            const SizedBox(height: 8),
            _grid([
              for (final s in stages) _stat('${s['label']}', s['count'] ?? 0),
              _stat('Calls overdue', d['calls_due'] ?? 0, hot: (d['calls_due'] ?? 0) > 0),
              _stat('New leads this week', d['new_leads_week'] ?? 0),
            ]),
            const SectionTitle('Deals to close'),
            if (deals.isEmpty) const EmptyState('No open deals yet.'),
            for (final c in deals)
              Tile(
                onTap: () => _open(context, c),
                child: Row(children: [
                  Expanded(
                      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Text('${c['name']}', maxLines: 1, overflow: TextOverflow.ellipsis, style: Sc.body(15, weight: 600)),
                    Text('${c['next'] ?? 'No next step set'} · ${c['owner']}', maxLines: 2, overflow: TextOverflow.ellipsis, style: Sc.body(11, color: Sc.muted)),
                  ])),
                  const SizedBox(width: 8),
                  Pill(c['reply_waiting'] == true ? 'Replied' : '${c['stage']}', tone: c['reply_waiting'] == true ? 'alert' : 'neutral'),
                ]),
              ),
            if (replies.isNotEmpty) ...[
              const SectionTitle('Replies waiting'),
              for (final r in replies)
                Tile(onTap: () => _open(context, r), child: Text('${r['name']} · ${r['owner']}', maxLines: 2, overflow: TextOverflow.ellipsis, style: Sc.body(14))),
            ],
            const SectionTitle('Demos'),
            if (demos.isEmpty) const EmptyState('No demos booked.'),
            for (final m in demos)
              Tile(
                onTap: m['company_id'] == null ? null : () => _open(context, {'id': m['company_id'], 'name': m['company']}),
                child: Text('${m['company']} · ${m['when']}', maxLines: 2, overflow: TextOverflow.ellipsis, style: Sc.body(14)),
              ),
            const SectionTitle('Onboarding'),
            if (onboarding.isEmpty) const EmptyState('No business is mid-onboarding.'),
            for (final o in onboarding)
              Tile(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Row(children: [
                    Expanded(child: Text('${o['name']}', maxLines: 1, overflow: TextOverflow.ellipsis, style: Sc.body(15, weight: 600))),
                    Text('${o['percent']}%', style: Sc.body(12, color: Sc.muted)),
                  ]),
                  const SizedBox(height: 6),
                  LinearProgressIndicator(value: ((o['percent'] ?? 0) as num) / 100, minHeight: 4),
                  const SizedBox(height: 4),
                  Text('Next: ${o['next']}', maxLines: 2, overflow: TextOverflow.ellipsis, style: Sc.body(11, color: Sc.muted)),
                ]),
              ),
            const SectionTitle('Account managers'),
            for (final t in team)
              Tile(
                child: Row(children: [
                  Expanded(child: Text('${t['name']}', maxLines: 1, overflow: TextOverflow.ellipsis, style: Sc.body(14, weight: 600))),
                  Text('${t['deals']} deals · ${t['replies']} replies · ${t['emails_week']} emails', style: Sc.body(11, color: Sc.muted)),
                ]),
              ),
          ]);
        },
      );
}

class OpsBoardScreen extends StatelessWidget {
  const OpsBoardScreen({super.key, required this.session});
  final Session session;

  @override
  Widget build(BuildContext context) => Loader<Map<String, dynamic>>(
        load: () => session.api.get('/board/ops'),
        builder: (context, d, reload) {
          final t = Map<String, dynamic>.from(d['totals'] as Map? ?? const {});
          final clients = _list(d['clients']);
          final alerts = _list(d['alerts']);
          return ListView(padding: const EdgeInsets.fromLTRB(12, 8, 12, 24), children: [
            _boardTitle('OPS', 'Every client\'s properties now'),
            HeroCard(accent: true, children: [
              Text('COLLECTED THIS MONTH', style: Sc.body(12, color: Sc.onAccent.withValues(alpha: .85))),
              const SizedBox(height: 6),
              Text(kes(t['collected_month'] ?? 0), style: Sc.head(24, color: Sc.onAccent)),
              Text('${t['clients'] ?? 0} clients · ${t['units'] ?? 0} units · ${t['occupancy'] ?? 0}% let',
                  style: Sc.body(13, color: Sc.onAccent.withValues(alpha: .9))),
            ]),
            const SizedBox(height: 8),
            _grid([
              _stat('Vacant units', t['vacant'] ?? 0),
              _stat('Tenant arrears', kes(t['arrears'] ?? 0)),
              _stat('Owed to scharge', kes(t['scharge_due'] ?? 0), hot: ((t['scharge_due'] ?? 0) as num) > 0),
              _stat('Repairs open', t['repairs_open'] ?? 0),
            ]),
            if (alerts.isNotEmpty) ...[
              const SectionTitle('Needs attention'),
              for (final a in alerts) Notice(a['level'] == 'bad' ? 'Overdue' : 'Check', '${a['text']}', alert: a['level'] != 'info'),
            ],
            const SectionTitle('Clients'),
            if (clients.isEmpty) const EmptyState('No clients yet.'),
            for (final c in clients)
              Tile(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Row(children: [
                    Expanded(child: Text('${c['name']}', maxLines: 1, overflow: TextOverflow.ellipsis, style: Sc.body(15, weight: 600))),
                    Pill('${c['money']}', tone: c['money'] == 'Not set up' ? 'alert' : 'neutral'),
                  ]),
                  const SizedBox(height: 4),
                  Text('${c['units']} units · ${c['occupancy']}% let · ${c['vacant']} vacant · ${c['repairs_open']} repairs',
                      maxLines: 2, overflow: TextOverflow.ellipsis, style: Sc.body(11, color: Sc.muted)),
                  Text('Collected ${kes(c['collected_month'] ?? 0)} · arrears ${kes(c['arrears'] ?? 0)} · last bills ${c['last_invoice_month'] ?? 'none'}',
                      maxLines: 2, overflow: TextOverflow.ellipsis, style: Sc.body(11, color: Sc.muted)),
                  if (((c['scharge_due'] ?? 0) as num) > 0)
                    Text('Owes scharge ${kes(c['scharge_due'])}${c['scharge_due_date'] != null ? ' · due ${shortDate('${c['scharge_due_date']}')}' : ''}',
                        style: Sc.body(11, weight: 600, color: Sc.alert)),
                ]),
              ),
          ]);
        },
      );
}
