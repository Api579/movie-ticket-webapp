<?php
header('Content-Type: text/plain');
echo "REMOTE_ADDR: " . ($_SERVER['REMOTE_ADDR'] ?? '') . "\n";
echo "X-Forwarded-For: " . ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '') . "\n";
echo "CF-Connecting-IP: " . ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? '') . "\n";
echo "True-Client-IP: " . ($_SERVER['HTTP_TRUE_CLIENT_IP'] ?? '') . "\n";
