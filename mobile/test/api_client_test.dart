import 'dart:convert';
import 'dart:typed_data';

import 'package:asistcontrol/core/api/api_client.dart';
import 'package:asistcontrol/core/storage/secure_store.dart';
import 'package:dio/dio.dart';

import 'package:flutter_test/flutter_test.dart';

// Sin sesión guardada: no hay token ni celular
class _EmptyStore extends SecureStore {
  @override
  Future<String?> token() async => null;
  @override
  Future<String?> deviceId() async => null;
}

class _CountingAdapter implements HttpClientAdapter {
  int calls = 0;

  @override
  Future<ResponseBody> fetch(
    RequestOptions o,
    Stream<Uint8List>? _,
    Future<void>? _,
  ) async {
    calls++;
    await Future<void>.delayed(const Duration(milliseconds: 10));
    return ResponseBody.fromString(
      jsonEncode({'ok': true}),
      200,
      headers: {
        Headers.contentTypeHeader: [Headers.jsonContentType],
      },
    );
  }

  @override
  void close({bool force = false}) {}
}

void main() {
  test('GETs iguales en vuelo comparten una sola petición', () async {
    final adapter = _CountingAdapter();
    final api = ApiClient(
      _EmptyStore(),
      dio: Dio(BaseOptions(baseUrl: 'http://x/'))..httpClientAdapter = adapter,
    );

    await Future.wait([
      api.get('me/summary'),
      api.get('me/summary'),
      api.get('me/profile'),
    ]);
    expect(adapter.calls, 2);

    await api.get('me/summary'); // ya terminó: se vuelve a pedir
    expect(adapter.calls, 3);
  });
}
