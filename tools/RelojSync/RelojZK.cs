using System.Net.Sockets;
using System.Text;

namespace RelojSync;

/// <summary>
/// Relojes ZKTeco (los de ZKTime / ZKAccess / BioTime: MB160, SpeedFace, K40, etc.), puerto 4370,
/// protocolo propietario (el mismo de pyzk / zklib), en TCP (equipos actuales) o UDP (equipos viejos):
///   paquete  cmd (2) | checksum (2) | sesión (2) | reply (2) | datos       (todo little endian)
///   en TCP va precedido de 50 50 82 7D | largo (4).
/// Solo se LEE (checadas, usuarios, hora) y se puede poner la hora; nunca se borra nada del reloj,
/// así ZKTime / BioTime siguen funcionando igual si también lo usan.
/// La clave de comunicación (Comm Key) debe estar en 0 (el catálogo no guarda clave).
/// Mismo código que application/libraries/RelojZK.php del demo, probado contra un simulador.
/// </summary>
internal static class RelojZK
{
    const ushort CMD_CONNECT = 1000, CMD_EXIT = 1001, CMD_AUTH = 1102;
    const ushort CMD_ACK_OK = 2000, CMD_ACK_UNAUTH = 2005;
    const ushort CMD_PREPARE_DATA = 1500, CMD_DATA = 1501, CMD_FREE_DATA = 1502, CMD_PREPARE_BUFFER = 1503, CMD_READ_BUFFER = 1504;
    const ushort CMD_GET_FREE_SIZES = 50, CMD_GET_TIME = 201, CMD_SET_TIME = 202, CMD_OPTIONS_RRQ = 11;
    const ushort CMD_USERTEMP_RRQ = 9, CMD_ATTLOG_RRQ = 13;
    const byte FCT_USER = 5;
    const int USHRT_MAX = 65535;
    const int TIMEOUT = 10000;

    // ------------------------------------------------------------------ operaciones públicas

    /// <summary>ID numérico estable del reloj para el catálogo (sale de su número de serie).</summary>
    public static string ObtenerId(string ip, int puerto)
    {
        using var c = Conexion.Abrir(ip, puerto);
        string serie = c.Opcion("~SerialNumber");
        if (serie == "") serie = c.Opcion("MAC");
        return IdDeSerie(serie);
    }

    /// <summary>Todas las checadas del reloj, con la fecha en hora local del reloj.</summary>
    public static List<Evento1> LeerEventos(string ip, int puerto, long deviceId)
    {
        using var c = Conexion.Abrir(ip, puerto);
        string serie = c.Opcion("~SerialNumber");
        if (serie == "") serie = c.Opcion("MAC");
        string id = IdDeSerie(serie);
        if (id != "" && id != deviceId.ToString())
            throw new InvalidOperationException($"En {ip} respondió el reloj {id}, se esperaba {deviceId}.");
        return c.Checadas();
    }

    public static DateTime Hora(string ip, int puerto)
    {
        using var c = Conexion.Abrir(ip, puerto);
        return c.Hora();
    }

    public static void PonerHora(string ip, int puerto, DateTime horaLocal)
    {
        using var c = Conexion.Abrir(ip, puerto);
        c.PonerHora(horaLocal);
    }

    public static List<UsuarioReloj> Usuarios(string ip, int puerto)
    {
        using var c = Conexion.Abrir(ip, puerto);
        return c.Usuarios().Select(u => new UsuarioReloj(u.emp, u.nombre, 0, 0, 0)).ToList();
    }

    /// <summary>
    /// El catálogo necesita un ID numérico de hasta 18 dígitos. Si la serie ya es numérica se usa tal
    /// cual; si trae letras (p. ej. "CQZ7224560123") se saca un número fijo (FNV-1a de 64 bits).
    /// </summary>
    internal static string IdDeSerie(string serie)
    {
        serie = serie.Trim();
        if (serie == "") return "";
        if (serie.Length <= 18 && serie.All(char.IsAsciiDigit) && long.TryParse(serie, out var n) && n > 0) return n.ToString();
        ulong h = 14695981039346656037;
        foreach (byte b in Encoding.ASCII.GetBytes(serie.ToUpperInvariant())) h = (h ^ b) * 1099511628211;
        return (h % 900_000_000_000_000UL + 100_000_000_000_000UL).ToString();   // 15 dígitos
    }

    // ------------------------------------------------------------------ conexión

    sealed class Conexion : IDisposable
    {
        readonly string _ip;
        readonly int _puerto;
        readonly bool _tcp;
        TcpClient? _cli;
        NetworkStream? _s;
        UdpClient? _udp;
        ushort _sesion, _reply = USHRT_MAX - 1;
        (int usuarios, int registros)? _tamanos;

        Conexion(string ip, int puerto, bool tcp) { _ip = ip; _puerto = puerto; _tcp = tcp; }

        /// <summary>Primero TCP (equipos actuales); si no abre o no contesta, UDP (equipos viejos).</summary>
        public static Conexion Abrir(string ip, int puerto)
        {
            Exception errTcp;
            var c = new Conexion(ip, puerto, true);
            try { c.Conectar(); return c; }
            catch (Exception ex)
            {
                c.Dispose();
                if (ex is ClaveException || (ex is InvalidOperationException && ex.Message.Contains("protocolo ZKTeco"))) throw;
                errTcp = ex.GetBaseException();
            }
            var u = new Conexion(ip, puerto, false);
            try { u.Conectar(); return u; }
            catch (Exception ex)
            {
                u.Dispose();
                if (ex is ClaveException) throw;
                throw new InvalidOperationException($"El reloj ZKTeco {ip}:{puerto} no contesta ({errTcp.Message}).");
            }
        }

        void Conectar()
        {
            if (_tcp)
            {
                _cli = new TcpClient();
                if (!_cli.ConnectAsync(_ip, _puerto).Wait(TIMEOUT)) throw new IOException("no abrió la conexión");
                _s = _cli.GetStream();
                _s.ReadTimeout = TIMEOUT; _s.WriteTimeout = TIMEOUT;
            }
            else
            {
                _udp = new UdpClient();
                _udp.Client.ReceiveTimeout = TIMEOUT;
                _udp.Connect(_ip, _puerto);
            }
            var r = Comando(CMD_CONNECT);
            _sesion = r.sesion;
            if (r.cmd == CMD_ACK_UNAUTH)
            {
                // El catálogo no guarda Comm Key: se intenta con 0 por si el reloj la pide aunque esté en 0.
                r = Comando(CMD_AUTH, LlaveComunicacion(0, _sesion));
                if (r.cmd != CMD_ACK_OK) throw new ClaveException();
            }
            else if (r.cmd != CMD_ACK_OK)
                throw new IOException($"el reloj no aceptó la conexión (respuesta {r.cmd})");
        }

        public void Dispose()
        {
            if (_s != null || _udp != null)
            {
                try { Comando(CMD_EXIT); } catch { }
            }
            _s?.Dispose(); _cli?.Dispose(); _udp?.Dispose();
            _s = null; _cli = null; _udp = null;
        }

        // -------------------------------------------------------------- consultas

        public string Opcion(string nombre)
        {
            try
            {
                var r = Comando(CMD_OPTIONS_RRQ, Encoding.ASCII.GetBytes(nombre + "\0"));
                if (r.cmd != CMD_ACK_OK) return "";
                var p = Texto(r.datos).Split('=', 2);
                return p.Length == 2 ? p[1].Trim() : "";
            }
            catch (Exception ex) when (ex is IOException or SocketException or InvalidOperationException) { return ""; }
        }

        (int usuarios, int registros) Tamanos()
        {
            if (_tamanos is { } t) return t;
            var r = Comando(CMD_GET_FREE_SIZES);
            if (r.cmd != CMD_ACK_OK || r.datos.Length < 80) throw new InvalidOperationException("El reloj no informó cuántos registros tiene.");
            int I(int i) => BitConverter.ToInt32(r.datos, i * 4);
            _tamanos = (I(4), I(8));
            return _tamanos.Value;
        }

        public List<Evento1> Checadas()
        {
            var lista = new List<Evento1>();
            int registros = Tamanos().registros;
            if (registros <= 0) return lista;
            var d = LeerBuffer(CMD_ATTLOG_RRQ);
            if (d.Length < 4) return lista;
            int total = (int)BitConverter.ToUInt32(d, 0);
            int tam = total / Math.Max(1, registros);

            void Agregar(string emp, uint t, byte estado, byte verif)
            {
                // RelojEvento guarda el usuario como número: los no numéricos no son empleados del sistema
                if (!uint.TryParse(emp, out var usuario) || usuario == 0) return;
                var fh = DecodificarHora(t);
                if (fh == null) return;
                lista.Add(new Evento1((uint)(fh.Value - DateTime.UnixEpoch).TotalSeconds, usuario, estado, verif));
            }

            if (tam == 8)
            {
                // Equipos viejos: traen el uid interno, se traduce al No. de empleado
                var porUid = Usuarios().GroupBy(u => u.uid).ToDictionary(g => g.Key, g => g.First().emp);
                for (int i = 4; i + 8 <= d.Length; i += 8)
                {
                    ushort uid = BitConverter.ToUInt16(d, i);
                    Agregar(porUid.TryGetValue(uid, out var e) ? e : uid.ToString(), BitConverter.ToUInt32(d, i + 3), d[i + 7], d[i + 2]);
                }
            }
            else if (tam == 16)
            {
                for (int i = 4; i + 16 <= d.Length; i += 16)
                    Agregar(BitConverter.ToUInt32(d, i).ToString(), BitConverter.ToUInt32(d, i + 4), d[i + 9], d[i + 8]);
            }
            else
            {
                // 40 bytes (firmware actual): uid (2) | No. de empleado (24, texto) | estado (1) | hora (4) | verificación (1) ...
                for (int i = 4; i + 40 <= d.Length; i += 40)
                {
                    string emp = Texto(d, i + 2, 24);
                    if (emp == "") emp = BitConverter.ToUInt16(d, i).ToString();
                    Agregar(emp, BitConverter.ToUInt32(d, i + 27), d[i + 31], d[i + 26]);
                }
            }
            return lista;
        }

        public List<(ushort uid, string emp, string nombre)> Usuarios()
        {
            var lista = new List<(ushort, string, string)>();
            int usuarios = Tamanos().usuarios;
            if (usuarios <= 0) return lista;
            var d = LeerBuffer(CMD_USERTEMP_RRQ, FCT_USER);
            if (d.Length < 4) return lista;
            int total = (int)BitConverter.ToUInt32(d, 0);
            int tam = total / Math.Max(1, usuarios);
            if (tam == 28)
            {
                for (int i = 4; i + 28 <= d.Length; i += 28)
                    lista.Add((BitConverter.ToUInt16(d, i), BitConverter.ToUInt32(d, i + 24).ToString(), Texto(d, i + 8, 8)));
            }
            else
            {
                for (int i = 4; i + 72 <= d.Length; i += 72)
                {
                    ushort uid = BitConverter.ToUInt16(d, i);
                    string emp = Texto(d, i + 48, 24);
                    lista.Add((uid, emp != "" ? emp : uid.ToString(), Texto(d, i + 11, 24)));
                }
            }
            return lista;
        }

        public DateTime Hora()
        {
            var r = Comando(CMD_GET_TIME);
            if (r.cmd != CMD_ACK_OK || r.datos.Length < 4) throw new InvalidOperationException("El reloj ZKTeco no informó su hora.");
            return DecodificarHora(BitConverter.ToUInt32(r.datos, 0)) ?? throw new InvalidOperationException("El reloj ZKTeco regresó una hora inválida.");
        }

        public void PonerHora(DateTime d)
        {
            uint t = (uint)((((d.Year % 100) * 12 * 31 + (d.Month - 1) * 31 + d.Day - 1) * 86400)
                + (d.Hour * 60 + d.Minute) * 60 + d.Second);
            var r = Comando(CMD_SET_TIME, BitConverter.GetBytes(t));
            if (r.cmd != CMD_ACK_OK) throw new InvalidOperationException("El reloj ZKTeco no aceptó el cambio de hora.");
        }

        // -------------------------------------------------------------- protocolo

        /// <summary>Bloques grandes (checadas, usuarios): se preparan en el buffer del reloj y se leen en trozos.</summary>
        byte[] LeerBuffer(ushort cmd, byte fct = 0)
        {
            var pedido = new byte[11];
            pedido[0] = 1;
            BitConverter.GetBytes(cmd).CopyTo(pedido, 1);
            BitConverter.GetBytes((uint)fct).CopyTo(pedido, 3);
            var r = Comando(CMD_PREPARE_BUFFER, pedido);
            if (r.cmd == CMD_DATA) return r.datos;
            if (r.cmd != CMD_ACK_OK || r.datos.Length < 5) throw new InvalidOperationException("El reloj ZKTeco no pudo preparar la información.");
            int total = (int)BitConverter.ToUInt32(r.datos, 1);
            int max = _tcp ? 0xFFC0 : 16 * 1024;
            using var ms = new MemoryStream(total);
            for (int inicio = 0; inicio < total;)
            {
                int n = Math.Min(max, total - inicio);
                ms.Write(LeerTrozo(inicio, n));
                inicio += n;
            }
            try { Comando(CMD_FREE_DATA); } catch { }
            return ms.ToArray();
        }

        byte[] LeerTrozo(int inicio, int n)
        {
            var p = new byte[8];
            BitConverter.GetBytes((uint)inicio).CopyTo(p, 0);
            BitConverter.GetBytes((uint)n).CopyTo(p, 4);
            var r = Comando(CMD_READ_BUFFER, p);
            if (r.cmd == CMD_DATA) return r.datos;
            if (r.cmd != CMD_PREPARE_DATA) throw new InvalidOperationException($"Respuesta inesperada del reloj ZKTeco al leer datos ({r.cmd}).");
            int total = (int)BitConverter.ToUInt32(r.datos, 0);
            using var ms = new MemoryStream(total);
            while (ms.Length < total)
            {
                var q = Recibir();
                if (q.cmd != CMD_DATA) throw new InvalidOperationException("Se interrumpió la lectura de datos del reloj ZKTeco.");
                ms.Write(q.datos);
            }
            Recibir();   // ACK_OK final
            return ms.ToArray()[..total];
        }

        (ushort cmd, ushort sesion, byte[] datos) Comando(ushort cmd, byte[]? datos = null)
        {
            datos ??= [];
            var p = new byte[8 + datos.Length];
            BitConverter.GetBytes(cmd).CopyTo(p, 0);
            BitConverter.GetBytes(_sesion).CopyTo(p, 4);
            BitConverter.GetBytes(_reply).CopyTo(p, 6);
            datos.CopyTo(p, 8);
            ushort chk = Checksum(p);
            _reply = (ushort)((_reply + 1) % USHRT_MAX);
            BitConverter.GetBytes(chk).CopyTo(p, 2);
            BitConverter.GetBytes(_reply).CopyTo(p, 6);

            if (_tcp)
            {
                var f = new byte[8 + p.Length];
                f[0] = 0x50; f[1] = 0x50; f[2] = 0x82; f[3] = 0x7D;
                BitConverter.GetBytes((uint)p.Length).CopyTo(f, 4);
                p.CopyTo(f, 8);
                _s!.Write(f);
            }
            else _udp!.Send(p, p.Length);

            if (cmd == CMD_EXIT) return (CMD_ACK_OK, _sesion, []);
            return Recibir();
        }

        (ushort cmd, ushort sesion, byte[] datos) Recibir()
        {
            byte[] pk;
            try
            {
                if (_tcp)
                {
                    var top = LeerExacto(8);
                    if (top[0] != 0x50 || top[1] != 0x50 || top[2] != 0x82 || top[3] != 0x7D)
                        throw new InvalidOperationException("El equipo respondió, pero no habla el protocolo ZKTeco (¿es otra marca o el puerto equivocado?).");
                    uint largo = BitConverter.ToUInt32(top, 4);
                    if (largo < 8 || largo > 16 * 1024 * 1024) throw new InvalidOperationException("Paquete inválido del reloj ZKTeco.");
                    pk = LeerExacto((int)largo);
                }
                else
                {
                    System.Net.IPEndPoint? ep = null;
                    pk = _udp!.Receive(ref ep);
                }
            }
            catch (Exception ex) when (ex is IOException or SocketException)
            {
                throw new IOException($"el reloj {_ip}:{_puerto} no respondió a tiempo", ex);
            }
            if (pk.Length < 8) throw new InvalidOperationException("Paquete incompleto del reloj ZKTeco.");
            _reply = BitConverter.ToUInt16(pk, 6);
            return (BitConverter.ToUInt16(pk, 0), BitConverter.ToUInt16(pk, 4), pk[8..]);
        }

        byte[] LeerExacto(int n)
        {
            var b = new byte[n];
            int leidos = 0;
            while (leidos < n)
            {
                int k = _s!.Read(b, leidos, n - leidos);
                if (k <= 0) throw new IOException("el reloj cerró la conexión");
                leidos += k;
            }
            return b;
        }
    }

    sealed class ClaveException() : InvalidOperationException(
        "El reloj ZKTeco tiene clave de comunicación (Comm Key). Ponla en 0 en el reloj: Menú > Comunicación > Conexión PC > Contraseña.");

    // ------------------------------------------------------------------ utilidades

    internal static ushort Checksum(byte[] b)
    {
        long sum = 0;
        int n = b.Length, i = 0;
        while (n > 1)
        {
            sum += b[i] | (b[i + 1] << 8);
            if (sum > USHRT_MAX) sum -= USHRT_MAX;
            i += 2; n -= 2;
        }
        if (n > 0) sum += b[^1];
        while (sum > USHRT_MAX) sum -= USHRT_MAX;
        sum = ~sum;
        while (sum < 0) sum += USHRT_MAX;
        return (ushort)sum;
    }

    /// <summary>Clave de comunicación (Comm Key) cifrada como la espera el reloj.</summary>
    internal static byte[] LlaveComunicacion(int clave, ushort sesion, byte ticks = 50)
    {
        uint k = 0;
        for (int i = 0; i < 32; i++) if (((clave >> i) & 1) != 0) k |= 1u << (31 - i);
        k += sesion;
        var b = BitConverter.GetBytes(k);
        b = [(byte)(b[0] ^ 'Z'), (byte)(b[1] ^ 'K'), (byte)(b[2] ^ 'S'), (byte)(b[3] ^ 'O')];
        b = [b[2], b[3], b[0], b[1]];
        return [(byte)(b[0] ^ ticks), (byte)(b[1] ^ ticks), ticks, (byte)(b[3] ^ ticks)];
    }

    /// <summary>Hora codificada del reloj → fecha local; null si no es una fecha válida.</summary>
    internal static DateTime? DecodificarHora(uint t)
    {
        int seg = (int)(t % 60); t /= 60;
        int min = (int)(t % 60); t /= 60;
        int h = (int)(t % 24); t /= 24;
        int dia = (int)(t % 31) + 1; t /= 31;
        int mes = (int)(t % 12) + 1; t /= 12;
        int anio = (int)t + 2000;
        if (anio > 2099 || dia > DateTime.DaysInMonth(anio, mes)) return null;
        return new DateTime(anio, mes, dia, h, min, seg);
    }

    static string Texto(byte[] b, int inicio = 0, int largo = -1)
    {
        if (largo < 0) largo = b.Length - inicio;
        largo = Math.Max(0, Math.Min(largo, b.Length - inicio));
        int fin = Array.IndexOf(b, (byte)0, inicio, largo);
        int n = (fin < 0 ? inicio + largo : fin) - inicio;
        var s = Encoding.UTF8.GetString(b, inicio, n);
        if (s.Contains('\uFFFD')) s = Encoding.Latin1.GetString(b, inicio, n);
        return s.Trim();
    }
}
