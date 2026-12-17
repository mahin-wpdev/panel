# C-DATA FD1104SN OLT support

The C-DATA FD1104SN adapter uses the OLT documented read-only Telnet inventory
command: show olt <pon-port> online-onu, for each of its four PON ports.
The parser records ONU ID, MAC, model/type and distance. Only after all four
PON queries return valid inventory responses does a sync update the known ONU
online/offline state. It does not issue configuration, reboot, deregister,
delete, or firmware commands.

Connection fields use the OLT record management host/port and username/
encrypted password. When management host is loopback, the adapter falls back
to the existing CLI host/port fields.

The FD1104SN Telnet adapter is read-only for inventory sync. Existing V-SOL
support remains separate. Destructive ONU operations remain disabled for
C-DATA until their command flow is independently verified.
