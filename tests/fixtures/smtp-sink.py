"""Loopback SMTP capture for synthetic browser fixtures; never a mail relay."""

import asyncio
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
messages = []
(root / "smtp-messages.json").write_text("[]")


async def client(reader, writer):
    writer.write(b"220 test.local ESMTP\r\n")
    await writer.drain()
    target = ""
    try:
        while line := await reader.readline():
            command = line.decode(errors="replace").strip()
            if command.upper().startswith("EHLO"):
                reply = b"250-test.local\r\n250 8BITMIME\r\n"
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
                item = {"to": target}
                code = re.search(r">\s*([0-9]{6})\s*<", text)
                link = re.search(r'https?://[^\s"<>]+/(?:reset-password|invitation)#[^\s"<>]+', text)
                if code:
                    item["code"] = code.group(1)
                if link:
                    item["resetUrl"] = link.group(0)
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
    server = await asyncio.start_server(client, "127.0.0.1", 0, limit=10000000)
    (root / "smtp-port").write_text(str(server.sockets[0].getsockname()[1]))
    async with server:
        await server.serve_forever()


asyncio.run(main())
