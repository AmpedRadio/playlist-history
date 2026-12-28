# Security policy

## Reporting a vulnerability

Please do not open a public issue for a security problem.

Use **Report a vulnerability** on this repository's Security tab. Only the maintainers can see the report. Include what you did, what happened, and which version you used.

## Supported versions

Only the newest release gets security fixes.

## Using it safely

- Names come from outside sources. Escape them before you show them on a page.
- Original messages can hold more than the song, such as sponsor names. Do not show `payload` to visitors.
- This package does not check who sends a report. Do that before you call `record()`, or read a message that was sent to you. The page of each source in [docs](docs/README.md) says what it offers for that.
- Do not let visitors choose the server for `AzuraCastSource`, or they can make your server connect to others inside your network.
