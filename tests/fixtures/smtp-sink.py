"""Loopback SMTP capture for synthetic browser fixtures; never a mail relay."""

import asyncio
import base64
import ssl
import email
import email.policy
import html
import json
import os
from pathlib import Path
import re
import sys


root = Path(sys.argv[1]).resolve()
if not re.fullmatch(r"/tmp/ethionext-phase3-[a-zA-Z0-9_]+", str(root)) or not root.is_dir():
    raise RuntimeError("A disposable browser runtime is required.")
os.umask(0o077)
tls = "--tls" in sys.argv[2:]
messages = []
(root / "smtp-messages.json").write_text("[]")


async def client(reader, writer):
    writer.write(b"220 test.local ESMTP\r\n")
    await writer.drain()
    target = ""
    authorized = not tls
    try:
        while line := await reader.readline():
            command = line.decode(errors="replace").strip()
            if command.upper().startswith("EHLO"):
                reply = b"250-test.local\r\n" + (b"250-AUTH PLAIN\r\n" if tls else b"") + b"250 8BITMIME\r\n"
            elif tls and command.upper().startswith("AUTH PLAIN "):
                try:
                    identity, user, password = base64.b64decode(command.split()[2]).decode().split("\0")
                    authorized = user == "operator" and password == (root / "smtp-password").read_text()
                except (ValueError, UnicodeError):
                    authorized = False
                reply = b"235 Authenticated\r\n" if authorized else b"535 Authentication failed\r\n"
            elif not authorized:
                reply = b"530 Authentication required\r\n"
            elif command.upper().startswith("RCPT TO:"):
                target = command.split(":", 1)[1].strip().strip("<>")
                reply = b"250 OK\r\n"
            elif command.upper() == "DATA":
                writer.write(b"354 End with dot\r\n")
                await writer.drain()
                parts = []
                while (line := await reader.readline()) not in [b".\r\n", b""]:
                    parts.append(line[1:] if line.startswith(b"..") else line)
                message = email.message_from_bytes(b"".join(parts), policy=email.policy.default)
                text = html.unescape("\n".join(
                    part.get_content() for part in message.walk()
                    if part.get_content_type() in ["text/plain", "text/html"]
                ))
                types = {part.get_content_type() for part in message.walk()}
                item = {"to": target, "html": "text/html" in types, "plain": "text/plain" in types,
                        "unicode": "የ" in text, "subject": str(message["Subject"])}
                code = re.search(r">\s*([0-9]{6})\s*<", text)
                link = re.search(r'https?://[^\s"<>]+/(?:reset-password|invitation)#[^\s"<>]+', text)
                if code:
                    item["code"] = code.group(1)
                if link:
                    item["resetUrl"] = link.group(0)
                if code or link:
                    kind = "verification" if code else ("invitation" if "/invitation#" in link.group(0) else "recovery")
                    markup = next(part.get_content() for part in message.walk() if part.get_content_type() == "text/html")
                    if code:
                        markup = markup.replace(code.group(1), "••••••")
                    markup = re.sub(r'https?://[^"<>\s]+', '#redacted-link', markup)
                    (root / ("redacted-" + kind + ".html")).write_text(markup)
                    if not (item["html"] and item["plain"] and item["unicode"]):
                        raise RuntimeError("Authentication message requires HTML, plain text and Unicode.")
                messages.append(item)
                temporary = root / "smtp-messages.tmp"
                temporary.write_text(json.dumps(messages))
                temporary.replace(root / "smtp-messages.json")
                reply = b"250 Accepted\r\n"
            elif command.upper() == "QUIT":
                writer.write(b"221 Bye\r\n")
                await writer.drain()
                break
            else:
                reply = b"250 OK\r\n"
            writer.write(reply)
            await writer.drain()
    finally:
        writer.close()


async def main():
    context = None
    if tls:
        context = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
        context.load_cert_chain(root / "cert.pem", root / "key.pem")
    server = await asyncio.start_server(client, "127.0.0.1", 0, limit=10000000, ssl=context)
    (root / "smtp-port").write_text(str(server.sockets[0].getsockname()[1]))
    async with server:
        await server.serve_forever()


asyncio.run(main())
