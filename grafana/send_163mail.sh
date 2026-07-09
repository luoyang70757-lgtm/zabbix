#!/bin/bash
# Zabbix Alert Script for 163 SMTP via openssl
TO="$1"
SUBJECT="$2"
BODY="$3"

# Send email via openssl SMTP
{
  sleep 2
  echo "EHLO smtp.163.com"
  sleep 1
  echo "AUTH LOGIN"
  sleep 1
  echo "MTgzMjI1MzI2NDNAMTYzLmNvbQ=="
  sleep 1
  echo "WUFnRXgzNVlCQWhrQXc2Nw=="
  sleep 1
  echo "MAIL FROM:<18322532643@163.com>"
  sleep 1
  echo "RCPT TO:<$TO>"
  sleep 1
  echo "DATA"
  sleep 1
  echo "From: Zabbix <18322532643@163.com>"
  echo "To: $TO"
  echo "Subject: $SUBJECT"
  echo "Content-Type: text/plain; charset=UTF-8"
  echo "MIME-Version: 1.0"
  echo ""
  echo "$BODY"
  echo "."
  sleep 1
  echo "QUIT"
} | openssl s_client -connect smtp.163.com:465 -quiet 2>/dev/null

# openssl returns non-zero even on success; always exit 0
exit 0
