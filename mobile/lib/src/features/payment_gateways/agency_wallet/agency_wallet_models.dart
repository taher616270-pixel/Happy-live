import 'package:general/src/core/index.dart';

/// The answers of the charging agency wallet endpoints (top-up, withdraw, the typed ID, the figures, the movements). Every coin figure and every price is kept as the
/// text the server sent (up to 9e15 coins, dollars to the cent): the screens write them with AppNum, nothing here multiplies, divides or prices anything.
String _text(dynamic v) => v == null ? '' : v.toString();

List<T> _list<T>(dynamic value, T Function(Map<String, dynamic>) build) =>
    value is List ? value.whereType<Map<String, dynamic>>().map(build).toList() : <T>[];

/// A way to pay the agency top-up: a bank the admin wrote, with the transfer details as PLAIN TEXT (shown with a copy button, never as HTML).
class TopupMethod {
  const TopupMethod({required this.id, required this.title, required this.photo, required this.details});

  final int id;
  final String title;
  final String photo;
  final String details;

  factory TopupMethod.fromJson(Map<String, dynamic> json) => TopupMethod(
        id: parseValue<int>(json['id'], 0),
        title: _text(json['title']),
        photo: _text(json['photo']),
        details: _text(json['description']),
      );

  static List<TopupMethod> listFrom(dynamic value) => _list(value, TopupMethod.fromJson);
}

/// A package of a top-up method: the coins, the price, the admin discount and the price after it (all from the server).
class TopupProduct {
  const TopupProduct({required this.id, required this.coins, required this.usd, required this.discountPercent, required this.usdDue});

  final int id;
  final String coins;
  final String usd;
  final String? discountPercent;
  final String usdDue;

  bool get hasDiscount => discountPercent != null && discountPercent!.isNotEmpty && double.tryParse(discountPercent!) != 0;

  factory TopupProduct.fromJson(Map<String, dynamic> json) => TopupProduct(
        id: parseValue<int>(json['id'], 0),
        coins: _text(json['coins']),
        usd: _text(json['usd']),
        discountPercent: json['discount_percent'] == null ? null : _text(json['discount_percent']),
        usdDue: _text(json['usd_due']),
      );

  static List<TopupProduct> listFrom(dynamic value) => _list(value, TopupProduct.fromJson);
}

enum RequestStatus { pending, approved, rejected }

RequestStatus _status(dynamic v) => switch (_text(v)) {
      'approved' => RequestStatus.approved,
      'rejected' => RequestStatus.rejected,
      _ => RequestStatus.pending,
    };

/// A top-up request the agent made: the figures he saw, and where the admin's verdict stands.
class TopupRequest {
  const TopupRequest({
    required this.id,
    required this.coins,
    required this.usd,
    required this.usdDue,
    required this.status,
    required this.createdAt,
    this.discountPercent,
    this.rejectReason,
    this.decidedAt,
    this.method = '',
    this.receiptUrl = '',
  });

  final int id;
  final String coins;
  final String usd;
  final String usdDue;
  final String? discountPercent;
  final RequestStatus status;

  /// The name of the method the agent paid through, and where the receipt picture is.
  final String method;
  final String receiptUrl;
  final String? rejectReason;
  final String createdAt;
  final String? decidedAt;

  factory TopupRequest.fromJson(Map<String, dynamic> json) => TopupRequest(
        id: parseValue<int>(json['id'], 0),
        coins: _text(json['coins']),
        usd: _text(json['usd']),
        usdDue: _text(json['usd_due']),
        discountPercent: json['discount_percent'] == null ? null : _text(json['discount_percent']),
        status: _status(json['status']),
        rejectReason: json['reject_reason'] == null ? null : _text(json['reject_reason']),
        createdAt: _text(json['created_at']),
        decidedAt: json['decided_at'] == null ? null : _text(json['decided_at']),
        method: _text(json['method']),
        receiptUrl: _text(json['receipt_url']),
      );

  static List<TopupRequest> listFrom(dynamic value) => _list(value, TopupRequest.fromJson);
}

/// A field the agent fills for a withdraw method (account number, holder name…).
class WithdrawField {
  const WithdrawField({required this.id, required this.name, required this.type, required this.required});

  final int id;
  final String name;
  final String type;
  final bool required;

  bool get isNumber => type == 'number';

  factory WithdrawField.fromJson(Map<String, dynamic> json) => WithdrawField(
        id: parseValue<int>(json['id'], 0),
        name: _text(json['name']),
        type: _text(json['type']),
        required: json['required'] == true || json['required'] == 1,
      );
}

/// A way to take the balance out, with its own commission and limits (dollars).
class WithdrawMethod {
  const WithdrawMethod({
    required this.id,
    required this.name,
    required this.image,
    required this.feePercent,
    required this.minAmount,
    required this.maxAmount,
    required this.instructions,
    required this.fields,
    this.minCoins,
    this.maxCoins,
  });

  final int id;
  final String name;
  final String? image;
  final String feePercent;
  final String minAmount;
  final String? maxAmount;
  final String instructions;
  final List<WithdrawField> fields;

  /// The limits in coins at the coin price (the server works them out); null when the price is not set.
  final String? minCoins;
  final String? maxCoins;

  factory WithdrawMethod.fromJson(Map<String, dynamic> json) => WithdrawMethod(
        id: parseValue<int>(json['id'], 0),
        name: _text(json['name']),
        image: json['image'] == null || _text(json['image']).isEmpty ? null : _text(json['image']),
        feePercent: _text(json['fee_percent']),
        minAmount: _text(json['min_amount']),
        maxAmount: json['max_amount'] == null ? null : _text(json['max_amount']),
        instructions: _text(json['instructions']),
        fields: _list(json['fields'], WithdrawField.fromJson),
        minCoins: json['min_coins'] == null ? null : _text(json['min_coins']),
        maxCoins: json['max_coins'] == null ? null : _text(json['max_coins']),
      );

  static List<WithdrawMethod> listFrom(dynamic value) => _list(value, WithdrawMethod.fromJson);
}

/// What the agent can still ask for (coins), what is held for open requests, the coins the agency has, and the one coin price N.
class WithdrawOverview {
  const WithdrawOverview({required this.available, required this.held, required this.rate, String? balance}) : balance = balance ?? available;

  final String available;
  final String held;
  final String rate;

  /// The coins of the agency (what a transfer can spend); the server sends it, an older server leaves it out and it reads as [available].
  final String balance;

  factory WithdrawOverview.fromJson(Map<String, dynamic> json) => WithdrawOverview(
        available: _text(json['available']),
        held: _text(json['held']),
        rate: _text(json['rate']),
        balance: json['balance'] == null ? null : _text(json['balance']),
      );
}

/// The server's quote of a withdrawal: the dollars, the commission and the net to be paid out. The app only shows it.
class WithdrawQuote {
  const WithdrawQuote({required this.coins, required this.usd, required this.feePercent, required this.fee, required this.net});

  final String coins;
  final String usd;
  final String feePercent;
  final String fee;
  final String net;

  factory WithdrawQuote.fromJson(Map<String, dynamic> json) => WithdrawQuote(
        coins: _text(json['coins']),
        usd: _text(json['usd']),
        feePercent: _text(json['fee_percent']),
        fee: _text(json['fee']),
        net: _text(json['net']),
      );
}

class WithdrawRequest {
  const WithdrawRequest({
    required this.id,
    required this.method,
    required this.coins,
    required this.usd,
    required this.fee,
    required this.net,
    required this.status,
    required this.createdAt,
    this.rejectReason,
    this.decidedAt,
  });

  final int id;
  final String method;
  final String coins;
  final String usd;
  final String fee;
  final String net;
  final RequestStatus status;
  final String? rejectReason;
  final String createdAt;
  final String? decidedAt;

  factory WithdrawRequest.fromJson(Map<String, dynamic> json) => WithdrawRequest(
        id: parseValue<int>(json['id'], 0),
        method: _text(json['method']),
        coins: _text(json['coins']),
        usd: _text(json['usd']),
        fee: _text(json['fee']),
        net: _text(json['net']),
        status: _status(json['status']),
        rejectReason: json['reject_reason'] == null ? null : _text(json['reject_reason']),
        createdAt: _text(json['created_at']),
        decidedAt: json['decided_at'] == null ? null : _text(json['decided_at']),
      );

  static List<WithdrawRequest> listFrom(dynamic value) => _list(value, WithdrawRequest.fromJson);
}

enum ResolveKind { self, user, agency }

ResolveKind? _kind(dynamic v) => switch (_text(v)) {
      'self' => ResolveKind.self,
      'user' => ResolveKind.user,
      'agency' => ResolveKind.agency,
      _ => null,
    };

/// What a typed ID is: the agent himself (dollars to his own coins), a person (by UID), or a charging agency. When it is two things the screen lets the agent choose.
class ResolveMatch {
  const ResolveMatch({required this.kind, required this.name, required this.image, required this.ref, this.frozen = false, this.uid = ''});

  final ResolveKind kind;
  final String name;
  final String image;

  /// The key the transfer endpoint takes (a person's internal id, an agency number).
  final String ref;
  final bool frozen;

  /// The UID of a person (the one that was typed); empty for an agency, whose number is the [ref].
  final String uid;

  /// An agency is drawn square, a person (and the agent himself) a circle.
  bool get person => kind != ResolveKind.agency;

  static List<ResolveMatch> listFrom(dynamic data) {
    final matches = data is Map ? data['matches'] : null;
    final out = <ResolveMatch>[];
    if (matches is List) {
      for (final m in matches.whereType<Map<String, dynamic>>()) {
        final kind = _kind(m['kind']);
        if (kind == null) continue;
        out.add(ResolveMatch(kind: kind, name: _text(m['name']), image: _text(m['image']), ref: _text(m['ref']), frozen: m['frozen'] == true, uid: _text(m['uid'])));
      }
    }
    return out;
  }
}

enum StatsPeriod { day, week, month }

class CoinsCount {
  const CoinsCount({required this.count, required this.coins});

  final int count;
  final String coins;

  factory CoinsCount.fromJson(dynamic json) =>
      json is Map<String, dynamic> ? CoinsCount(count: parseValue<int>(json['count'], 0), coins: _text(json['coins'])) : const CoinsCount(count: 0, coins: '0');
}

/// The figures of the home: what the agency transferred, what came in, what waits for the admin, what was withdrawn, in the period asked for.
class AgencyStats {
  const AgencyStats({required this.transfers, required this.topupsIn, required this.pendingTopups, required this.pendingWithdrawals, required this.withdrawn, this.series = const []});

  final CoinsCount transfers;
  final CoinsCount topupsIn;
  final CoinsCount pendingTopups;
  final CoinsCount pendingWithdrawals;
  final String withdrawn;

  /// The coins transferred in each slice of the period (the shape of the small chart; the totals beside it are the figures).
  final List<int> series;

  factory AgencyStats.fromJson(Map<String, dynamic> json) {
    final pending = json['pending'] is Map<String, dynamic> ? json['pending'] as Map<String, dynamic> : const <String, dynamic>{};
    final withdrawn = json['withdrawn'] is Map<String, dynamic> ? (json['withdrawn'] as Map<String, dynamic>)['coins'] : null;
    return AgencyStats(
      transfers: CoinsCount.fromJson(json['transfers']),
      topupsIn: CoinsCount.fromJson(json['topups_in']),
      pendingTopups: CoinsCount.fromJson(pending['topups']),
      pendingWithdrawals: CoinsCount.fromJson(pending['withdrawals']),
      withdrawn: withdrawn == null ? '0' : _text(withdrawn),
      series: json['series'] is List ? (json['series'] as List).map((v) => AppNum.toInt64(v)).toList() : const [],
    );
  }
}

enum ActivityKind { topup, transfer, withdraw }

/// One movement of the agency in the list of the latest movements.
class ActivityItem {
  const ActivityItem({
    required this.kind,
    required this.id,
    required this.coins,
    required this.status,
    required this.at,
    required this.counterpartyName,
    required this.counterpartyImage,
    required this.square,
    this.usd,
  });

  final ActivityKind kind;
  final int id;
  final String coins;
  final String? usd;
  final RequestStatus status;
  final String at;
  final String counterpartyName;
  final String counterpartyImage;

  /// The other side is drawn square (a method, an agency) or a circle (a person).
  final bool square;

  factory ActivityItem.fromJson(Map<String, dynamic> json) {
    final other = json['counterparty'] is Map<String, dynamic> ? json['counterparty'] as Map<String, dynamic> : const <String, dynamic>{};
    return ActivityItem(
      kind: switch (_text(json['kind'])) {
        'transfer' => ActivityKind.transfer,
        'withdraw' => ActivityKind.withdraw,
        _ => ActivityKind.topup,
      },
      id: parseValue<int>(json['id'], 0),
      coins: _text(json['coins']),
      usd: json['usd'] == null ? null : _text(json['usd']),
      status: _status(json['status']),
      at: _text(json['at']),
      counterpartyName: _text(other['name']),
      counterpartyImage: _text(other['image']),
      square: _text(other['shape']) != 'circle',
    );
  }
}

class ActivityPage {
  const ActivityPage({required this.items, required this.next});

  final List<ActivityItem> items;
  final String? next;

  factory ActivityPage.fromJson(Map<String, dynamic> json) => ActivityPage(
        items: _list(json['items'], ActivityItem.fromJson),
        next: json['next'] == null || _text(json['next']).isEmpty ? null : _text(json['next']),
      );
}
