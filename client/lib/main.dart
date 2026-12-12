import 'package:flutter/material.dart';

void main() {
  runApp(const _DiagApp());
}

class _DiagApp extends StatelessWidget {
  const _DiagApp();

  @override
  Widget build(BuildContext context) {
    return const MaterialApp(
      debugShowCheckedModeBanner: false,
      home: Scaffold(
        backgroundColor: Colors.green,
        body: Center(
          child: Text(
            'DIAG 0409',
            style: TextStyle(color: Colors.black, fontSize: 36),
          ),
        ),
      ),
    );
  }
}
