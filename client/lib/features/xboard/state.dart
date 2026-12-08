import 'package:shtong/common/common.dart';
import 'package:shtong/providers/action.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

import 'api_client.dart';
import 'models.dart';

part 'generated/xboard.g.dart';

class XboardState {
  const XboardState({
    this.baseUrl = '',
    this.email = '',
    this.authed = false,
    this.subscribe,
    this.userInfo,
    this.plans = const [],
    this.servers = const [],
    this.serversEtag,
    this.orders = const [],
    this.paymentMethods = const [],
    this.tickets = const [],
    this.invite,
    this.trafficLogs = const [],
    this.appConfig,
    this.busy = false,
    this.initialized = false,
  });

  final String baseUrl;
  final String email;
  final bool authed;
  final XboardSubscribe? subscribe;
  final XboardUserInfo? userInfo;
  final List<XboardPlan> plans;
  final List<XboardNode> servers;
  final String? serversEtag;
  final List<XboardOrder> orders;
  final List<XboardPaymentMethod> paymentMethods;
  final List<XboardTicket> tickets;
  final XboardInviteInfo? invite;
  final List<XboardTrafficLog> trafficLogs;
  final XboardAppConfig? appConfig;
  final bool busy;
  final bool initialized;

  XboardState copyWith({
    String? baseUrl,
    String? email,
    bool? authed,
    XboardSubscribe? subscribe,
    XboardUserInfo? userInfo,
    List<XboardPlan>? plans,
    List<XboardNode>? servers,
    String? serversEtag,
    List<XboardOrder>? orders,
    List<XboardPaymentMethod>? paymentMethods,
    List<XboardTicket>? tickets,
    XboardInviteInfo? invite,
    List<XboardTrafficLog>? trafficLogs,
    XboardAppConfig? appConfig,
    bool? busy,
    bool? initialized,
  }) {
    return XboardState(
      baseUrl: baseUrl ?? this.baseUrl,
      email: email ?? this.email,
      authed: authed ?? this.authed,
      subscribe: subscribe ?? this.subscribe,
      userInfo: userInfo ?? this.userInfo,
      plans: plans ?? this.plans,
      servers: servers ?? this.servers,
      serversEtag: serversEtag ?? this.serversEtag,
      orders: orders ?? this.orders,
      paymentMethods: paymentMethods ?? this.paymentMethods,
      tickets: tickets ?? this.tickets,
      invite: invite ?? this.invite,
      trafficLogs: trafficLogs ?? this.trafficLogs,
      appConfig: appConfig ?? this.appConfig,
      busy: busy ?? this.busy,
      initialized: initialized ?? this.initialized,
    );
  }
}

@Riverpod(keepAlive: true)
class Xboard extends _$Xboard {
  XboardApiClient? _client;
  String? _authData;

  @override
  XboardState build() {
    return const XboardState();
  }

  XboardApiClient _api() {
    final client = _client;
    if (client != null) return client;
    final api = XboardApiClient(baseUrl: state.baseUrl, authData: _authData);
    _client = api;
    return api;
  }

  void _dropClient() {
    _client = null;
  }

  Future<T> _guarded<T>(Future<T> Function() run) async {
    state = state.copyWith(busy: true);
    try {
      return await run();
    } finally {
      state = state.copyWith(busy: false);
    }
  }

  Future<void> init() async {
    if (state.initialized) return;
    final preferences = Preferences();
    final baseUrl = await preferences.getXboardBaseUrl() ?? '';
    final email = await preferences.getXboardEmail() ?? '';
    _authData = await preferences.getXboardAuthData();
    state = state.copyWith(
      baseUrl: baseUrl,
      email: email,
      authed: _authData != null && _authData!.isNotEmpty,
      initialized: true,
    );
    if (state.authed) {
      await refreshSubscribe().catchError((Object _) {});
      await refreshUserInfo().catchError((Object _) {});
    }
  }

  Future<void> setBaseUrl(String raw) async {
    final baseUrl = normalizePanelBaseUrl(raw);
    if (baseUrl == state.baseUrl) return;
    await Preferences().saveXboardBaseUrl(baseUrl);
    if (state.authed) {
      await Preferences().clearXboardAuth();
      _authData = null;
    }
    _dropClient();
    state = const XboardState().copyWith(baseUrl: baseUrl, initialized: true);
  }

  Future<void> _saveSession(String email, String token, String authData) async {
    final preferences = Preferences();
    await preferences.saveXboardEmail(email);
    await preferences.saveXboardAuthData(authData);
    await preferences.saveXboardSubscribeToken(token);
    _authData = authData;
    _dropClient();
    state = state.copyWith(email: email, authed: true);
  }

  Future<void> login(String email, String password) async {
    final result = await _guarded(() => _api().login(email, password));
    await _saveSession(email, result.token, result.authData);
    await refreshSubscribe();
    await refreshUserInfo();
  }

  Future<void> register(
    String email,
    String password, {
    String? inviteCode,
    String? emailCode,
  }) async {
    final result = await _guarded(
      () => _api().register(
        email,
        password,
        inviteCode: inviteCode,
        emailCode: emailCode,
      ),
    );
    await _saveSession(email, result.token, result.authData);
    await refreshSubscribe();
    await refreshUserInfo();
  }

  Future<void> forgetPassword(
    String email,
    String emailCode,
    String password,
  ) async {
    await _guarded(() => _api().forget(email, emailCode, password));
  }

  Future<void> sendEmailCode(String email) async {
    await _guarded(() => _api().sendEmailVerify(email));
  }

  Future<void> logout() async {
    await Preferences().clearXboardAuth();
    _authData = null;
    _dropClient();
    state = XboardState(baseUrl: state.baseUrl, initialized: true);
  }

  Future<void> refreshUserInfo() async {
    final info = await _guarded(() => _api().userInfo());
    state = state.copyWith(userInfo: info);
  }

  Future<void> refreshSubscribe() async {
    final subscribe = await _guarded(() => _api().getSubscribe());
    await Preferences().saveXboardSubscribeToken(subscribe.token);
    state = state.copyWith(subscribe: subscribe);
  }

  Future<void> refreshPlans({bool guest = false}) async {
    final plans = await _guarded(() => _api().planFetch(guest: guest));
    state = state.copyWith(plans: plans);
  }

  Future<void> refreshServers() async {
    final result = await _guarded(
      () => _api().serverFetch(etag: state.serversEtag),
    );
    if (result.notModified) return;
    state = state.copyWith(servers: result.nodes, serversEtag: result.etag);
  }

  Future<void> refreshOrders() async {
    final orders = await _guarded(() => _api().orderFetch());
    state = state.copyWith(orders: orders);
  }

  Future<void> refreshPaymentMethods() async {
    final methods = await _guarded(() => _api().getPaymentMethods());
    state = state.copyWith(paymentMethods: methods);
  }

  Future<void> refreshTickets() async {
    final tickets = await _guarded(() => _api().ticketFetch());
    state = state.copyWith(tickets: tickets);
  }

  Future<XboardTicket> refreshTicketDetail(int id) async {
    final ticket = await _guarded(() => _api().ticketDetail(id));
    final tickets = [
      for (final item in state.tickets)
        if (item.id == id) ticket else item,
    ];
    state = state.copyWith(tickets: tickets);
    return ticket;
  }

  Future<void> refreshInvite() async {
    final invite = await _guarded(() => _api().inviteFetch());
    state = state.copyWith(invite: invite);
  }

  Future<void> refreshTrafficLogs() async {
    final logs = await _guarded(() => _api().trafficLog());
    state = state.copyWith(trafficLogs: logs);
  }

  Future<void> refreshAppConfig() async {
    final config = await _guarded(() => _api().appConfigV2());
    state = state.copyWith(appConfig: config);
  }

  Future<String> createOrder(int planId, String period, {String? couponCode}) {
    return _guarded(
      () => _api().orderSave(planId, period, couponCode: couponCode),
    );
  }

  Future<XboardCheckoutResult> checkout(String tradeNo, int method) {
    return _guarded(() => _api().orderCheckout(tradeNo, method));
  }

  Future<int> checkOrder(String tradeNo) {
    return _guarded(() => _api().orderCheck(tradeNo));
  }

  Future<void> cancelOrder(String tradeNo) async {
    await _guarded(() => _api().orderCancel(tradeNo));
    await refreshOrders();
  }

  Future<void> saveTicket(String subject, int level, String message) async {
    await _guarded(() => _api().ticketSave(subject, level, message));
    await refreshTickets();
  }

  Future<void> replyTicket(int id, String message) async {
    await _guarded(() => _api().ticketReply(id, message));
    await refreshTicketDetail(id);
  }

  Future<void> closeTicket(int id) async {
    await _guarded(() => _api().ticketClose(id));
    await refreshTickets();
  }

  Future<void> generateInviteCode() async {
    await _guarded(() => _api().inviteSave());
    await refreshInvite();
  }

  Future<void> resetSubscription() async {
    await _guarded(() => _api().resetSecurity());
    await refreshSubscribe();
  }

  /// Creates a URL profile from the panel subscription, reusing the normal
  /// profile import path so update, override and validation all apply.
  /// The fetch uses the `flclash` User-Agent so the panel returns Mihomo
  /// YAML; the traffic header is already shown from [XboardSubscribe].
  Future<void> importSubscription() async {
    final subscribe = state.subscribe;
    if (subscribe == null || subscribe.subscribeUrl.isEmpty) {
      throw const XboardException('No subscription to import');
    }
    await _guarded(() async {
      final api = _api();
      final fetched = await api.fetchSubscription(subscribe.subscribeUrl);
      if (fetched.info.total > 0 && fetched.info.expire > 0) {
        state = state.copyWith(
          subscribe: XboardSubscribe(
            planId: subscribe.planId,
            token: subscribe.token,
            expiredAt: fetched.info.expire,
            upload: fetched.info.upload,
            download: fetched.info.download,
            transferEnable: fetched.info.total,
            email: subscribe.email,
            uuid: subscribe.uuid,
            deviceLimit: subscribe.deviceLimit,
            speedLimit: subscribe.speedLimit,
            nextResetAt: subscribe.nextResetAt,
            resetDay: subscribe.resetDay,
            subscribeUrl: subscribe.subscribeUrl,
            plan: subscribe.plan,
          ),
        );
      }
    });
    await ref
        .read(profilesActionProvider.notifier)
        .addProfileFromLink(
          subscribe.subscribeUrl,
          label: subscribe.plan?.name,
        );
  }
}
