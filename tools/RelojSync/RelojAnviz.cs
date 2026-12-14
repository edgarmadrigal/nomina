using System.Net.Sockets;

namespace RelojSync;

/// <summary>
/// Relojes Anviz (los de CrossChex en las gasolineras), puerto 5010, protocolo binario TC_B:
///   pedido    A5 | deviceId (4, BE) | cmd | largo (2, BE) | datos | CRC16 (2, byte bajo primero)
///   respuesta A5 | deviceId (4, BE) | cmd+0x80 | ret | largo (2, BE) | datos | CRC16
/// CRC16 = CRC-16/MCRF4XX (reflejado 0x8408, inicio 0xFFFF) sobre todo menos el CRC.
/// Las checadas (cmd 0x40) vienen de 25 en 25, 14 bytes cada una:
///   usuario (5, BE) | segundos desde 2000-01-02 00:00 en hora local (4, BE) | backup | tipo | work (3)
/// Solo se LEE: nunca se manda 0x4E (borrar / quitar la marca de nuevos), así CrossChex sigue igual.
/// Verificado 2026-12-09 contra el reloj de San Francisco: lo leído coincide con el Excel de CrossChex.
/// </summary>
internal static class RelojAnviz
{
    const int TIMEOUT_CONEXION = 10000;
    const int TIMEOUT_LECTURA  = 20000;
    static readonly DateTime EPOCA = new(2000, 1, 2);

    /// <summary>Hasta 4 pings (2 s c/u) al reloj; termina en cuanto contestan 2. No falla si no contestan.</summary>
    static void Despertar(string ip)
    {
        using var ping = new System.Net.NetworkInformation.Ping();
        int ok = 0;
        for (int i = 0; i < 4 && ok < 2; i++)
        {
            try { if (ping.Send(ip, 2000).Status == System.Net.NetworkInformation.IPStatus.Success) ok++; }
            catch (System.Net.NetworkInformation.PingException) { }
        }
    }

    sealed class Conexion : IDisposable
    {
        TcpClient _tcp = new();
        readonly NetworkStream _s;
        readonly uint _dev;

        public Conexion(string ip, int puerto, long deviceId)
        {
            _dev = (uint)deviceId;
            // Los relojes de las gasolineras (por Tailscale) solo contestan después de hacerles ping:
            // se "despiertan" antes de conectar y, si aun así no abre, se vuelve a intentar una vez.
            Despertar(ip);
            if (!_tcp.ConnectAsync(ip, puerto).Wait(TIMEOUT_CONEXION))
            {
                _tcp.Dispose();
                _tcp = new TcpClient();
                Despertar(ip);
                if (!_tcp.ConnectAsync(ip, puerto).Wait(TIMEOUT_CONEXION))
                    throw new InvalidOperationException($"El reloj {ip}:{puerto} no contesta (¿está prendida la PC de la gasolinera?).");
            }
            _s = _tcp.GetStream();
            _s.ReadTimeout = TIMEOUT_LECTURA;
            _s.WriteTimeout = TIMEOUT_LECTURA;
        }

        public byte[] Pedir(byte cmd, byte[]? datos = null)
        {
            datos ??= [];
            var f = new List<byte>(11 + datos.Length) { 0xA5,
                (byte)(_dev >> 24), (byte)(_dev >> 16), (byte)(_dev >> 8), (byte)_dev,
                cmd, (byte)(datos.Length >> 8), (byte)datos.Length };
            f.AddRange(datos);
            ushort crc = Crc(f, f.Count);
            f.Add((byte)crc); f.Add((byte)(crc >> 8));
            _s.Write(f.ToArray());

            // Se descartan respuestas a otro comando (el reloj puede mandar checadas en tiempo real, 0xDF)
            for (int vuelta = 0; vuelta < 5; vuelta++)
            {
                var h = LeerExacto(9);
                if (h[0] != 0xA5) throw new InvalidOperationException("Respuesta inválida del reloj Anviz.");
                int largo = (h[7] << 8) | h[8];
                var resto = LeerExacto(largo + 2);
                var todo = h.Concat(resto).ToArray();
                ushort crcResp = (ushort)(todo[^2] | (todo[^1] << 8));
                if (Crc(todo, todo.Length - 2) != crcResp) throw new InvalidOperationException("Respuesta del reloj Anviz con CRC incorrecto.");
                if (h[5] != (byte)(cmd + 0x80)) continue;
                if (h[6] != 0) throw new InvalidOperationException($"El reloj Anviz rechazó el comando 0x{cmd:X2} (código {h[6]}).");
                return resto[..largo];
            }
            throw new InvalidOperationException($"El reloj Anviz no contestó el comando 0x{cmd:X2}.");
        }

        byte[] LeerExacto(int n)
        {
            var b = new byte[n];
            int leidos = 0;
            while (leidos < n)
            {
                int r = _s.Read(b, leidos, n - leidos);
                if (r <= 0) throw new InvalidOperationException("El reloj Anviz cerró la conexión.");
                leidos += r;
            }
            return b;
        }

        public void Dispose() { _s?.Dispose(); _tcp.Dispose(); }
    }

    static ushort Crc(IReadOnlyList<byte> b, int n)
    {
        ushort crc = 0xFFFF;
        for (int i = 0; i < n; i++)
        {
            crc ^= b[i];
            for (int k = 0; k < 8; k++) crc = (ushort)((crc & 1) != 0 ? (crc >> 1) ^ 0x8408 : crc >> 1);
        }
        return crc;
    }

    /// <summary>Todas las checadas guardadas en el reloj (hora local), sin marcar nada en el reloj.</summary>
    public static List<Evento1> LeerEventos(string ip, int puerto, long deviceId)
    {
        using var c = new Conexion(ip, puerto, deviceId);
        var lista = new List<Evento1>();
        byte modo = 1;   // 1 = desde el principio (todas), 0 = continuar
        for (int paquete = 0; paquete < 20000; paquete++)
        {
            var d = c.Pedir(0x40, [modo, 25]);
            int n = d.Length == 0 ? 0 : d[0];
            if (n == 0) break;
            for (int i = 0; i < n; i++)
            {
                int o = 1 + i * 14;
                if (o + 14 > d.Length) break;
                ulong usuario = 0;
                for (int k = 0; k < 5; k++) usuario = (usuario << 8) | d[o + k];
                uint seg = (uint)((d[o + 5] << 24) | (d[o + 6] << 16) | (d[o + 7] << 8) | d[o + 8]);
                var local = EPOCA.AddSeconds(seg);
                uint unixLocal = (uint)(local - DateTime.UnixEpoch).TotalSeconds;
                lista.Add(new Evento1(unixLocal, (uint)Math.Min(usuario, uint.MaxValue), d[o + 9], d[o + 10]));
            }
            modo = 0;
        }
        return lista;
    }

    public static DateTime Hora(string ip, int puerto, long deviceId)
    {
        using var c = new Conexion(ip, puerto, deviceId);
        var d = c.Pedir(0x38);
        if (d.Length < 6) throw new InvalidOperationException("El reloj Anviz no informó su hora.");
        return new DateTime(2000 + d[0], d[1], d[2], d[3], d[4], d[5]);
    }

    public static void PonerHora(string ip, int puerto, long deviceId, DateTime local)
    {
        using var c = new Conexion(ip, puerto, deviceId);
        c.Pedir(0x39, [(byte)(local.Year - 2000), (byte)local.Month, (byte)local.Day, (byte)local.Hour, (byte)local.Minute, (byte)local.Second]);
    }
}
