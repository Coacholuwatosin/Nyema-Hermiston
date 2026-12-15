<?php
// Starts the blog editor's sign-in session. The settings must come before session_start(),
// otherwise PHP ignores them: the cookie is then readable by scripts and sent cross-site, and the
// server may clear an idle sign-in after its default 24 minutes instead of the configured time.
ini_set('session.cookie_httponly', 1);
ini_set('session.cookie_samesite', 'Strict');
ini_set('session.use_strict_mode', 1);
ini_set('session.gc_maxlifetime', SESSION_TIMEOUT);
if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ini_set('session.cookie_secure', 1);
session_start();
