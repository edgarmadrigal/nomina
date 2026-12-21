using System.Data;
using Microsoft.Data.SqlClient;

namespace RelojSync;

/// <summary>
/// Descarga los eventos nuevos de cada reloj activo de dbo.RelojDispositivo,
/// los guarda en dbo.RelojEvento y ejecuta dbo.ProcesaChecadasReloj.
/// </summary>
internal sealed class Sincronizador(string conexion)
{
    /// <param name="EventoIdBase">Se suma al id de evento de los BS2 al guardarlo. Cambia cada vez que se
    /// borra el registro del reloj, para que si el reloj reinicia la numeración las checadas nuevas no
    /// choquen con las viejas en la PK de RelojEvento (se descartarían como repetidas).</param>
    record Dispositivo(long DeviceId, string Descripcion, string Ip, int Puerto, string ZonaHoraria, long UltimoEventoId, string Sdk, long EventoIdBase);

    public int Ejecutar(long? soloDeviceId, bool procesar = true)
    {
        int errores = 0;
        var copiando = RelojesCopiando();
        foreach (var d in Dispositivos(soloDeviceId))
        {
            // El reloj acepta UNA conexión: si se están copiando rostros con él, no se cruza la descarga
            // (antes eso tiraba la copia). Sus checadas se bajan en la siguiente vuelta.
            if (copiando.Contains(d.DeviceId))
            {
                Log($"{d.Descripcion} ({d.Ip}): se saltó, se están copiando rostros con este reloj; se descarga en la siguiente vuelta.");
                continue;
            }
            try
            {
                DateTime inicio = HoraServidor();
                int n = DescargarConReintentos(d);
                int checadas = ActualizarEstado(d.DeviceId, null, inicio);
                Log($"{d.Descripcion} ({d.Ip}): {n} eventos nuevos, {checadas} checadas.");
                AjustarHora(d, inicio);
            }
            catch (Exception ex)
            {
                errores++;
                string msg = Explicar(ex.Message);
                Log($"ERROR {d.Descripcion} ({d.Ip}): {msg}");
                ActualizarEstado(d.DeviceId, msg, null);
            }
        }

        if (!procesar) return errores == 0 ? 0 : 2;
        var r = Procesar(soloDeviceId);
        Log($"Checadas insertadas: {r.insertadas}, ya existían: {r.yaExistian}, repetidas en 2 empresas: {r.repetidos}.");
        return errores == 0 ? 0 : 2;
    }

    // Diferencia (segundos) a partir de la cual se corrige la hora del reloj al descargar
    const int TOLERANCIA_HORA = 60;
    // Si esta PC y el servidor SQL difieren más que esto, la hora de la PC no es confiable y no se toca ningún reloj
    const int MAX_DIF_PC_SERVIDOR = 120;

    /// <summary>
    /// Después de cada descarga: si el reloj está desfasado más de TOLERANCIA_HORA lo pone a la hora
    /// de esta PC. Nunca hace fallar la descarga (solo deja aviso en el log).
    /// </summary>
    void AjustarHora(Dispositivo d, DateTime horaServidor)
    {
        try
        {
            double difPc = Math.Abs((DateTime.Now - horaServidor).TotalSeconds);
            if (difPc > MAX_DIF_PC_SERVIDOR)
            {
                Log($"{d.Descripcion} ({d.Ip}): NO se ajustó la hora: esta PC difiere {difPc:0} s del servidor SQL (revisa la hora de la PC).");
                return;
            }
            var (_, dif) = Hora(d.DeviceId);
            if (Math.Abs(dif) <= TOLERANCIA_HORA) return;
            var antes = PonerHora(d.DeviceId);
            Log($"{d.Descripcion} ({d.Ip}): hora corregida (traía {antes:yyyy-MM-dd HH:mm:ss}, {dif} s de diferencia).");
        }
        catch (Exception ex)
        {
            Log($"{d.Descripcion} ({d.Ip}): no se pudo revisar/ajustar la hora ({ex.Message}).");
        }
    }

    const int INTENTOS = 3;

    /// <summary>
    /// Algunos relojes rechazan la conexión de vez en cuando (red inestable, o
    /// Nomiplus conectado al mismo tiempo): se reintenta antes de marcar error.
    /// Lo ya guardado de un intento fallido no se duplica (PK de RelojEvento).
    /// </summary>
    int DescargarConReintentos(Dispositivo d)
    {
        for (int intento = 1; ; intento++)
        {
            try { return Descargar(d); }
            catch (Exception ex) when (intento < INTENTOS && EsErrorDeConexion(ex))
            {
                Log($"{d.Descripcion} ({d.Ip}): intento {intento} falló ({ex.Message}), reintentando...");
                Thread.Sleep(3000);
            }
        }
    }

    static bool EsErrorDeConexion(Exception ex) =>
        ex is not SqlException && (ex.Message.Contains("conectar") || ex.Message.Contains("código -1") ||
                                   ex is System.Net.Sockets.SocketException || ex is IOException || ex is AggregateException);

    /// <summary>Traduce los errores técnicos a una explicación para el usuario (se conserva el detalle técnico).</summary>
    static string Explicar(string msg)
    {
        string? causa = null;
        if (msg.Contains("se esperaba"))
            causa = "En esa IP respondió otro reloj. Revisa la IP en el catálogo.";
        else if (msg.Contains("código -102") || msg.Contains("código -101") || msg.Contains("No se pudo conectar") || msg.Contains("No connection could be made"))
            causa = $"El reloj no aceptó la conexión después de {INTENTOS} intentos. Puede estar apagado, sin red, " +
                    "o atendiendo otra conexión en ese momento (por ejemplo Nomiplus). Intenta de nuevo en unos minutos.";
        else if (msg.Contains("código -105") || msg.Contains("código -106") || msg.Contains("código -107") || msg.Contains("código -2"))
            causa = "Se perdió la comunicación con el reloj a media descarga (red inestable). Lo ya descargado se guardó; intenta de nuevo.";
        else if (msg.Contains("SQL") || msg.Contains("database") || msg.Contains("servidor"))
            causa = "No se pudo guardar en la base de datos.";
        return causa == null ? msg : $"{causa} [Detalle: {msg}]";
    }

    /// <summary>Relojes con una copia de rostros en curso (latido copiaHasta vigente).</summary>
    HashSet<long> RelojesCopiando()
    {
        var ids = new HashSet<long>();
        try
        {
            using var cn = Abrir();
            using var cmd = new SqlCommand("SELECT deviceId FROM dbo.RelojDispositivo WHERE copiaHasta > GETDATE()", cn);
            using var rd = cmd.ExecuteReader();
            while (rd.Read()) ids.Add(rd.GetInt64(0));
        }
        catch (Exception ex) { Log($"No se pudo revisar si hay copias de rostros en curso: {ex.Message}"); }
        return ids;
    }

    List<Dispositivo> Dispositivos(long? soloDeviceId, bool soloActivos = true)
    {
        using var cn = Abrir();
        // equipo: el reloj solo se alcanza desde esa máquina (p. ej. EDGAR por la VPN); las demás se lo saltan
        // al bajar todos. Pidiéndolo por su número se baja igual. ipOrigen: IP local desde la que se sale.
        bool conEquipo;
        using (var c0 = new SqlCommand("SELECT CASE WHEN COL_LENGTH('dbo.RelojDispositivo', 'equipo') IS NULL THEN 0 ELSE 1 END", cn))
            conEquipo = (int)c0.ExecuteScalar()! == 1;
        using var cmd = new SqlCommand(
            "SELECT deviceId, ISNULL(descripcion,''), ip, puerto, zonaHoraria, ultimoEventoId, sdk, eventoIdBase" +
            (conEquipo ? ", ipOrigen " : ", CAST(NULL AS VARCHAR(45)) ") +
            "FROM dbo.RelojDispositivo WHERE (activo = 1 OR @todos = 1) AND (@id IS NULL OR deviceId = @id)" +
            (conEquipo ? " AND (@id IS NOT NULL OR equipo IS NULL OR equipo = @equipo)" : ""), cn);
        cmd.Parameters.Add("@id", SqlDbType.BigInt).Value = (object?)soloDeviceId ?? DBNull.Value;
        cmd.Parameters.Add("@todos", SqlDbType.Bit).Value = !soloActivos;
        cmd.Parameters.Add("@equipo", SqlDbType.VarChar, 50).Value = Environment.MachineName;
        var lista = new List<Dispositivo>();
        using var rd = cmd.ExecuteReader();
        while (rd.Read())
        {
            lista.Add(new(rd.GetInt64(0), rd.GetString(1), rd.GetString(2), rd.GetInt32(3), rd.GetString(4), rd.GetInt64(5), rd.GetString(6), rd.GetInt64(7)));
            if (!rd.IsDBNull(8)) RelojAnviz.Origenes[rd.GetString(2)] = rd.GetString(8);
        }
        return lista;
    }

    Dispositivo Uno(long deviceId) =>
        Dispositivos(deviceId, soloActivos: false).FirstOrDefault()
        ?? throw new InvalidOperationException($"No existe el reloj {deviceId} en el catálogo.");

    // ------------------------------------------------------------------ comunicación (hora / borrar)

    /// <summary>Hora del reloj (en su hora local) y la diferencia en segundos contra la hora de esta PC.</summary>
    public (DateTime horaReloj, int diferencia) Hora(long deviceId)
    {
        var d = Uno(deviceId);
        var tz = TimeZoneInfo.FindSystemTimeZoneById(d.ZonaHoraria);
        var ahora = TimeZoneInfo.ConvertTimeFromUtc(DateTime.UtcNow, tz);
        DateTime reloj;
        switch (d.Sdk)
        {
            case "BS1":
                using (var r1 = Conectar1(d)) reloj = r1.HoraLocal();
                break;
            case "HV":
                reloj = RelojHanvon.Hora(d.Ip, d.Puerto) ?? throw new InvalidOperationException("Este reloj no informa su hora.");
                break;
            case "AN":
                reloj = RelojAnviz.Hora(d.Ip, d.Puerto, d.DeviceId);
                break;
            case "ZK":
                reloj = RelojZK.Hora(d.Ip, d.Puerto);
                break;
            default:
                using (var r2 = Conectar2(d)) reloj = TimeZoneInfo.ConvertTimeFromUtc(r2.HoraUtc(), tz);
                break;
        }
        return (reloj, (int)Math.Round((reloj - ahora).TotalSeconds));
    }

    /// <summary>Pone el reloj a la hora de esta PC (en la zona horaria del reloj). Regresa la hora anterior.</summary>
    public DateTime PonerHora(long deviceId)
    {
        var d = Uno(deviceId);
        var tz = TimeZoneInfo.FindSystemTimeZoneById(d.ZonaHoraria);
        DateTime antes;
        switch (d.Sdk)
        {
            case "BS1":
                using (var r1 = Conectar1(d))
                {
                    antes = r1.HoraLocal();
                    r1.PonerHoraLocal(TimeZoneInfo.ConvertTimeFromUtc(DateTime.UtcNow, tz));
                }
                break;
            case "HV":
                antes = RelojHanvon.Hora(d.Ip, d.Puerto) ?? DateTime.MinValue;
                RelojHanvon.PonerHora(d.Ip, d.Puerto, TimeZoneInfo.ConvertTimeFromUtc(DateTime.UtcNow, tz));
                break;
            case "AN":
                antes = RelojAnviz.Hora(d.Ip, d.Puerto, d.DeviceId);
                RelojAnviz.PonerHora(d.Ip, d.Puerto, d.DeviceId, TimeZoneInfo.ConvertTimeFromUtc(DateTime.UtcNow, tz));
                break;
            case "ZK":
                antes = RelojZK.Hora(d.Ip, d.Puerto);
                RelojZK.PonerHora(d.Ip, d.Puerto, TimeZoneInfo.ConvertTimeFromUtc(DateTime.UtcNow, tz));
                break;
            default:
                using (var r2 = Conectar2(d))
                {
                    antes = TimeZoneInfo.ConvertTimeFromUtc(r2.HoraUtc(), tz);
                    r2.PonerHoraUtc(DateTime.UtcNow);
                }
                break;
        }
        return antes;
    }

    /// <summary>
    /// Borra las checadas del reloj, pero ANTES las descarga todas y las guarda en RelojEvento
    /// (y las procesa a dbo.checadas). Si la descarga falla, no se borra nada.
    /// Regresa cuántos eventos se guardaron en la descarga previa.
    /// </summary>
    public int Borrar(long deviceId)
    {
        var d = Uno(deviceId);
        DateTime inicio = HoraServidor();
        int guardados = d.Sdk switch
        {
            "BS1" => BorrarBS1(d),
            "HV"  => BorrarHV(d),
            "AN"  => throw new InvalidOperationException("En los relojes Anviz no se borran las checadas desde aquí (se siguen usando con CrossChex)."),
            "ZK"  => throw new InvalidOperationException("En los relojes ZKTeco no se borran las checadas desde aquí (por si también se usan con ZKTime / BioTime)."),
            _     => BorrarBS2(d),
        };
        ActualizarEstado(d.DeviceId, null, inicio);
        Procesar(d.DeviceId);
        return guardados;
    }

    int BorrarBS2(Dispositivo d)
    {
        var tz = TimeZoneInfo.FindSystemTimeZoneById(d.ZonaHoraria);
        using var reloj = Conectar2(d);

        // Descarga lo pendiente en la misma conexión hasta que ya no llegue nada nuevo,
        // y borra inmediatamente para dejar la ventana más chica posible.
        long cursor = d.UltimoEventoId;
        int guardados = 0;
        for (int vuelta = 1; ; vuelta++)
        {
            int leidos = 0;
            foreach (var lote in reloj.LeerEventos((uint)cursor))
            {
                guardados += GuardarLoteBS2(d, lote, tz);
                cursor = lote[^1].id;
                leidos += lote.Count;
            }
            if (leidos == 0) break;
            if (vuelta >= 5)
                throw new InvalidOperationException("El reloj sigue recibiendo checadas; no se borró nada. Intenta en un momento.");
        }

        reloj.BorrarLog();

        // A partir de aquí el reloj puede reiniciar la numeración: se mueve la base por encima
        // de todo lo guardado y se reinicia el cursor.
        using var cn = Abrir();
        using var cmd = new SqlCommand(@"
            UPDATE dbo.RelojDispositivo
            SET eventoIdBase = (SELECT ISNULL(MAX(eventoId), 0) + 1 FROM dbo.RelojEvento WHERE deviceId = @d),
                ultimoEventoId = 0
            WHERE deviceId = @d;", cn);
        cmd.Parameters.Add("@d", SqlDbType.BigInt).Value = d.DeviceId;
        cmd.ExecuteNonQuery();
        return guardados;
    }

    int BorrarBS1(Dispositivo d)
    {
        using var reloj = Conectar1(d);
        int guardados = 0;
        int cuenta = -1;
        for (int vuelta = 1; ; vuelta++)
        {
            var eventos = reloj.LeerEventos();
            guardados += GuardarLocales(d, eventos);        // todo el log; la PK descarta lo ya guardado
            cuenta = eventos.Count;
            if (reloj.ContarEventos() <= cuenta) break;      // no entró nada mientras se guardaba
            if (vuelta >= 5)
                throw new InvalidOperationException("El reloj sigue recibiendo checadas; no se borró nada. Intenta en un momento.");
        }
        reloj.BorrarLog(cuenta);
        return guardados;
    }

    int BorrarHV(Dispositivo d)
    {
        // todas las checadas que tenga el reloj (la PK descarta lo ya guardado)
        var (devId, eventos) = RelojHanvon.LeerEventos(d.Ip, d.Puerto, new DateTime(2000, 1, 1));
        if (devId != "" && devId != d.DeviceId.ToString())
            throw new InvalidOperationException($"En {d.Ip} respondió el reloj {devId}, se esperaba {d.DeviceId}.");
        int guardados = GuardarLocales(d, eventos);
        RelojHanvon.BorrarRegistros(d.Ip, d.Puerto);
        return guardados;
    }

    // ------------------------------------------------------------------ usuarios del reloj

    const string SIN_ALTAS_ZK = "En los relojes ZKTeco las altas y bajas se hacen en el reloj o en ZKTime / BioTime.";
    const string SIN_ALTAS_BS1 = "El FaceStation de primera generación requiere enrolar al empleado con su rostro directamente en el reloj.";

    public List<UsuarioReloj> Usuarios(long deviceId)
    {
        var d = Uno(deviceId);
        switch (d.Sdk)
        {
            case "HV": return RelojHanvon.Usuarios(d.Ip, d.Puerto);
            case "ZK": return RelojZK.Usuarios(d.Ip, d.Puerto);
            case "BS1":
                using (var r = Conectar1(d)) return r.Usuarios();
            default:
                using (var r = Conectar2(d)) return UsuariosBS2.Listar(r);
        }
    }

    public ResultadoUsuarios Alta(long deviceId, IList<(string id, string nombre)> lista)
    {
        var d = Uno(deviceId);
        switch (d.Sdk)
        {
            case "HV": return RelojHanvon.Alta(d.Ip, d.Puerto, lista);
            case "BS1": throw new InvalidOperationException(SIN_ALTAS_BS1);
            case "ZK": throw new InvalidOperationException(SIN_ALTAS_ZK);
            default:
                using (var r = Conectar2(d)) return UsuariosBS2.Alta(r, lista);
        }
    }

    public ResultadoUsuarios Baja(long deviceId, IList<string> ids, bool soloSinRostro = false)
    {
        var d = Uno(deviceId);
        if (soloSinRostro && d.Sdk != "BS2")
            throw new InvalidOperationException("Quitar solo a los que no tienen rostro es para relojes BioStar 2.");
        switch (d.Sdk)
        {
            case "HV": return RelojHanvon.Baja(d.Ip, d.Puerto, ids);
            case "ZK": throw new InvalidOperationException(SIN_ALTAS_ZK);
            case "BS1":
                using (var r = Conectar1(d)) return r.Baja(ids);
            default:
                using (var r = Conectar2(d)) return UsuariosBS2.Baja(r, ids, soloSinRostro);
        }
    }

    /// <summary>
    /// Cambia nombres en VARIOS relojes BioStar 2, uno por uno (p. ej. agregar la empresa). Escribe el
    /// avance en el mismo formato que la copia para que la web lo muestre en la misma barra.
    /// </summary>
    public void RenombrarVarios(IList<(long deviceId, List<(string id, string nombre)> lista)> trabajos, string? progresoPath)
    {
        int n = trabajos.Count, cambiados = 0, errores = 0;
        void Escribir(bool activo, string destino, int hechos, int err, int total, string fase)
        {
            if (progresoPath == null) return;
            string Esc(string s) => s.Replace("\\", "\\\\").Replace("\"", "\\\"");
            int pct = total > 0 ? (int)Math.Round(100.0 * hechos / total) : 0;
            string fin = activo ? "null" : $"\"{DateTime.Now:yyyy-MM-dd HH:mm:ss}\"";
            string json = "{" +
                $"\"activo\":{(activo ? "true" : "false")},\"tipo\":\"nombres\",\"origen\":\"Nombres con empresa\",\"destino\":\"{Esc(destino)}\"," +
                $"\"lote\":null,\"total\":{total},\"copiados\":{hechos},\"yaTenian\":0,\"sinRostro\":0,\"errores\":{err},\"reemplazados\":0," +
                $"\"pct\":{pct},\"fase\":\"{fase}\",\"actualizado\":\"{DateTime.Now:yyyy-MM-dd HH:mm:ss}\",\"fin\":{fin}" + "}";
            try { File.WriteAllText(progresoPath, json); } catch { /* el progreso es informativo */ }
        }
        string ultimo = "";
        for (int i = 0; i < n; i++)
        {
            var d = Uno(trabajos[i].deviceId);
            ultimo = $"{d.Descripcion}  [Reloj {i + 1} de {n}]";
            string destino = ultimo;
            Escribir(true, destino, 0, 0, trabajos[i].lista.Count, "leyendo");
            try
            {
                using var r = Conectar2(d);
                var res = UsuariosBS2.Renombrar(r, trabajos[i].lista,
                    (hechos, err, total) => Escribir(true, destino, hechos, err, total, "copiando"));
                cambiados += res.Hechos.Count;
                errores += res.Errores.Count;
            }
            catch (Exception ex)
            {
                errores += trabajos[i].lista.Count;
                Console.Error.WriteLine($"ERROR en {d.Descripcion}: {ex.Message}");   // seguimos con los demás relojes
            }
        }
        Escribir(false, ultimo, cambiados, errores, cambiados + errores, errores > 0 && cambiados == 0 ? "error" : "terminado");
    }

    /// <summary>Números viejos borrados por cambio de número en la copia (se suman en un lote de varios relojes).</summary>
    int reemplazadosLote;

    /// <summary>Copia usuarios con rostro entre dos relojes BioStar 2 (mismo formato de rostro).</summary>
    /// <param name="progresoPath">Si se indica, se va escribiendo el avance (JSON) en ese archivo para que
    /// la web lo muestre en una barra. La operación corre en UNA sola conexión por reloj (mínimo churn) y
    /// reintenta/reconecta ante caídas (-907), que es lo que la hacía fallar en lotes grandes.</param>
    public ResultadoUsuarios CopiarRostros(long origenId, long destinoId, IList<string>? ids, bool reemplazar, string? progresoPath = null, bool incluirSinRostro = false, bool marcarFin = true, string? lote = null, bool borrarDestino = false)
    {
        var o = Uno(origenId);
        var d = Uno(destinoId);
        if (o.Sdk != "BS2" || d.Sdk != "BS2")
            throw new InvalidOperationException("Los rostros solo se pueden copiar entre relojes BioStar 2 (cada marca guarda el rostro en otro formato).");
        if (o.DeviceId == d.DeviceId) throw new InvalidOperationException("El origen y el destino son el mismo reloj.");

        // Estado que se va escribiendo en el progreso
        int lastH = 0, lastY = 0, lastS = 0, lastE = 0, lastT = 0;
        string? recon = null;              // JSON de la reconexión en curso (null = conectado)
        DateTime? inicioCopia = null;      // cuándo empezó a copiar (para el tiempo estimado)
        int hechosAlIniciar = 0;
        double segundosPerdidos = 0;       // tiempo reconectando (no cuenta para el estimado)
        DateTime ultimoLatido = DateTime.MinValue;
        DateTime ultimoAvance = DateTime.Now;   // última vez que hubo avance real (no del vigilante)
        DateTime? silencioDesde = null;         // el vigilante detectó que el reloj no contesta
        string relojEsperando = o.Descripcion;  // con qué reloj se está hablando ahora
        string faseActual = "leyendo";
        var candado = new object();
        string Esc(string s) => s.Replace("\\", "\\\\").Replace("\"", "\\\"");

        void Escribir(bool activo, string fase, string? mensaje = null)
        {
            lock (candado) EscribirSinCandado(activo, fase, mensaje);
        }

        void EscribirSinCandado(bool activo, string fase, string? mensaje)
        {
            // latido: avisa a la descarga automática que estos dos relojes están ocupados copiando
            if (activo && (DateTime.Now - ultimoLatido).TotalSeconds >= 60) { MarcarCopia(o.DeviceId, d.DeviceId, true); ultimoLatido = DateTime.Now; }
            if (progresoPath == null) return;
            int pct = lastT > 0 ? (int)Math.Round(100.0 * lastH / lastT) : 0;
            // tiempo estimado: ritmo de esta corrida sin contar el tiempo perdido reconectando
            string eta = "null";
            if (activo && inicioCopia != null && lastT > 0)
            {
                int hechos = lastH - hechosAlIniciar;
                double seg = (DateTime.Now - inicioCopia.Value).TotalSeconds - segundosPerdidos;
                if (hechos >= 20 && seg > 0) eta = ((int)((lastT - lastH) * seg / hechos)).ToString();
            }
            string fin = activo ? "null" : $"\"{DateTime.Now:yyyy-MM-dd HH:mm:ss}\"";
            string json = "{" +
                $"\"activo\":{(activo ? "true" : "false")}," +
                $"\"origen\":\"{Esc(o.Descripcion)}\",\"destino\":\"{Esc(d.Descripcion)}\",\"destinoId\":\"{d.DeviceId}\"," +
                $"\"lote\":{(lote == null ? "null" : $"\"{Esc(lote)}\"")}," +
                $"\"total\":{lastT},\"copiados\":{lastH},\"yaTenian\":{lastY},\"sinRostro\":{lastS},\"errores\":{lastE}," +
                $"\"reemplazados\":{reemplazadosLote},\"pct\":{pct},\"fase\":\"{fase}\",\"etaSeg\":{eta}," +
                $"\"reconexion\":{recon ?? "null"},\"mensaje\":{(mensaje == null ? "null" : $"\"{Esc(mensaje)}\"")}," +
                $"\"detenidos\":[{string.Join(",", detenidosLote.Select(x => $"\"{Esc(x)}\""))}]," +
                $"\"actualizado\":\"{DateTime.Now:yyyy-MM-dd HH:mm:ss}\",\"fin\":{fin}" +
                "}";
            try { File.WriteAllText(progresoPath, json); } catch { /* el progreso es informativo */ }
        }

        // Se perdió la conexión: se avisa con qué reloj, desde cuándo, en qué intento y la causa probable.
        void Reconectando(int intento, int codigo, DateTime desde, uint dev, int pausaSeg)
        {
            string reloj = dev == (uint)o.DeviceId ? o.Descripcion : d.Descripcion;
            string causa = pausaSeg > 0
                ? "Se cruzó con otra conexión: el reloj está ocupado (Nomiplus, otra copia o alguien en su menú). La copia se pone EN PAUSA para no pelearse con ella y se reanuda sola."
                : (codigo == -102 || codigo == -601 || codigo == -101
                    ? "El reloj no acepta la conexión: puede estar ocupado con otra conexión o sin señal."
                    : "Se cayó la conexión con el reloj (señal WiFi inestable o el reloj se reinició).");
            string pausa = pausaSeg > 0 ? $",\"pausa\":true,\"reanuda\":\"{DateTime.Now.AddSeconds(pausaSeg):yyyy-MM-dd HH:mm:ss}\"" : "";
            relojEsperando = reloj;
            recon = "{" + $"\"reloj\":\"{Esc(reloj)}\",\"intento\":{intento},\"codigo\":{codigo}," +
                    $"\"desde\":\"{desde:yyyy-MM-dd HH:mm:ss}\",\"causa\":\"{Esc(causa)}\"{pausa}" + "}";
            Escribir(true, pausaSeg > 0 ? "pausa" : "reconectando");
        }

        // Hubo avance real: si el vigilante había marcado "no contesta", ese tiempo no cuenta para el estimado.
        void Avance()
        {
            lock (candado)
            {
                if (silencioDesde != null) { segundosPerdidos += (DateTime.Now - silencioDesde.Value).TotalSeconds; silencioDesde = null; recon = null; }
                ultimoAvance = DateTime.Now;
            }
        }

        // Vigilante: una llamada al reloj puede quedarse esperando (p. ej. otra conexión lo tiene ocupado) sin
        // devolver error; si pasan 25 s sin avance se avisa en la barra que se sigue esperando.
        using var vigilante = new Timer(_ =>
        {
            lock (candado)
            {
                if (recon != null && silencioDesde == null) return;          // ya hay un aviso de reconexión
                if ((DateTime.Now - ultimoAvance).TotalSeconds < 25) return;
                silencioDesde ??= ultimoAvance;
                recon = "{" + $"\"reloj\":\"{Esc(relojEsperando)}\",\"intento\":0,\"codigo\":0," +
                        $"\"desde\":\"{silencioDesde:yyyy-MM-dd HH:mm:ss}\"," +
                        "\"causa\":\"El reloj no contesta: puede estar ocupado con otra conexión (Nomiplus, otra copia o alguien en su menú) o sin señal. Se sigue esperando su respuesta.\"}";
                EscribirSinCandado(true, faseActual == "leyendo" ? "leyendo" : "reconectando", null);
            }
        }, null, 15000, 15000);

        UsuariosBS2.SinLimite = true;
        UsuariosBS2.Detener = dev => dev == (uint)d.DeviceId && DetenerPedido(progresoPath, d.DeviceId);
        UsuariosBS2.OnReconectando = Reconectando;
        UsuariosBS2.OnRecuperado = seg => { lock (candado) { segundosPerdidos += seg; recon = null; silencioDesde = null; ultimoAvance = DateTime.Now; } };
        Escribir(true, "leyendo");
        try
        {
            relojEsperando = o.Descripcion;
            using var ro = ConectarInsistiendo(o, Reconectando, d.DeviceId);
            Avance();
            relojEsperando = d.Descripcion;
            using var rd = ConectarInsistiendo(d, Reconectando, d.DeviceId);
            Avance();
            recon = null;
            var res = UsuariosBS2.CopiarRostros(ro, rd, ids, reemplazar,
                (hechos, ya, sin, err, total, fase) =>
                {
                    Avance();
                    lastH = hechos; lastY = ya; lastS = sin; lastE = err; lastT = total;
                    if (fase == "copiando" && inicioCopia == null) { inicioCopia = DateTime.Now; hechosAlIniciar = hechos; }
                    faseActual = fase;
                    Escribir(true, fase);
                },
                incluirSinRostro, borrarDestino);
            reemplazadosLote += res.Reemplazados.Count;
            lastH = res.Hechos.Count; lastY = res.YaEstaban.Count; lastS = res.SinRostro.Count; lastE = res.Errores.Count;
            lastT = res.Hechos.Count + res.Errores.Count;
            // En un lote de varios relojes, solo el último marca "terminado"; los demás quedan "activo"
            // para que la barra no parpadee como si ya hubiera acabado todo.
            Escribir(!marcarFin, marcarFin ? "terminado" : "copiando");
            return res;
        }
        catch (CopiaDetenida)
        {
            detenidosLote.Add(d.Descripcion);
            try { if (progresoPath != null) File.Delete(progresoPath + ".detener"); } catch { }
            recon = null;
            Escribir(!marcarFin, "detenido", $"Se detuvo la copia hacia {d.Descripcion} a petición del usuario ({lastH} de {lastT} copiados).");
            throw;
        }
        catch (Exception ex)
        {
            recon = null;
            Escribir(!marcarFin, "error", $"{d.Descripcion}: {ex.Message}");
            throw;
        }
        finally
        {
            MarcarCopia(o.DeviceId, d.DeviceId, false);
            UsuariosBS2.OnReconectando = null;
            UsuariosBS2.OnRecuperado = null;
            UsuariosBS2.Detener = null;
            UsuariosBS2.SinLimite = false;
        }
    }

    /// <summary>Relojes cuya copia detuvo el usuario en este lote (se muestran en la barra).</summary>
    readonly List<string> detenidosLote = new();

    /// <summary>La web deja "progreso.json.detener" con el deviceId del reloj cuya copia hay que detener.</summary>
    static bool DetenerPedido(string? progresoPath, long deviceId)
    {
        if (progresoPath == null) return false;
        string f = progresoPath + ".detener";
        try { return File.Exists(f) && File.ReadAllText(f).Trim() == deviceId.ToString(); } catch { return false; }
    }

    /// <summary>
    /// Conecta sin rendirse (copias): si el reloj no acepta la conexión se avisa y se reintenta
    /// cada vez con más espera hasta que conteste o el usuario detenga la copia de ese reloj.
    /// </summary>
    static Reloj ConectarInsistiendo(Dispositivo d, Action<int, int, DateTime, uint, int> avisar, long destinoId)
    {
        var desde = DateTime.Now;
        for (int intento = 1; ; intento++)
        {
            UsuariosBS2.RevisarDetener((uint)destinoId);
            try { return Conectar2(d); }
            catch (InvalidOperationException ex) when (!ex.Message.Contains("se esperaba"))
            {
                // ocupado por otra conexión = cruce: pausa larga sin tocar el reloj; si no, reintento normal
                int pausa = UsuariosBS2.EsOcupado(ex.Message) ? UsuariosBS2.PAUSA_CRUCE_SEG : (intento <= 3 ? 5 : (intento <= 10 ? 15 : 30));
                avisar(intento, UsuariosBS2.CodigoDe(ex.Message, -1), desde, (uint)d.DeviceId, UsuariosBS2.EsOcupado(ex.Message) ? pausa : 0);
                UsuariosBS2.Esperar(pausa * 1000, (uint)destinoId);
            }
        }
    }

    /// <summary>
    /// Marca (o desmarca) los dos relojes como "copiando" en dbo.RelojDispositivo.copiaHasta para que la
    /// descarga automática no se conecte a ellos mientras tanto (el reloj acepta una sola conexión).
    /// Es un latido de 10 min: si la copia muere sin desmarcar, el reloj se libera solo.
    /// </summary>
    void MarcarCopia(long origen, long destino, bool copiando)
    {
        try
        {
            using var cn = Abrir();
            using var cmd = new SqlCommand(
                "UPDATE dbo.RelojDispositivo SET copiaHasta = CASE WHEN @si = 1 THEN DATEADD(MINUTE, 10, GETDATE()) ELSE NULL END " +
                "WHERE deviceId IN (@o, @d)", cn);
            cmd.Parameters.Add("@si", SqlDbType.Bit).Value = copiando;
            cmd.Parameters.Add("@o", SqlDbType.BigInt).Value = origen;
            cmd.Parameters.Add("@d", SqlDbType.BigInt).Value = destino;
            cmd.ExecuteNonQuery();
        }
        catch (Exception ex) { Console.Error.WriteLine($"No se pudo marcar la copia en curso: {ex.Message}"); }
    }

    /// <summary>
    /// Respaldo / verificación / restauración de rostros de un reloj BioStar 2 (RespaldoRostros). Mientras
    /// trabaja marca el reloj como ocupado (copiaHasta, renovado cada minuto) para que la descarga
    /// automática no se le cruce.
    /// </summary>
    public object Rostros(string accion, long deviceId, string archivo, IList<string>? ids = null, bool reemplazar = false, int cuantos = 50)
    {
        var d = Uno(deviceId);
        if (d.Sdk != "BS2") throw new InvalidOperationException("El respaldo de rostros es para relojes BioStar 2.");
        DateTime latido = DateTime.MinValue;
        void Latir() { if ((DateTime.Now - latido).TotalSeconds >= 60) { MarcarCopia(d.DeviceId, d.DeviceId, true); latido = DateTime.Now; } }
        Latir();
        try
        {
            using var r = Conectar2(d);
            switch (accion)
            {
                case "respaldar":
                    return RespaldoRostros.Exportar(r, archivo, (h, t) => Latir());
                case "verificar":
                    var v = RespaldoRostros.Verificar(r, archivo, cuantos);
                    return new { revisados = v.revisados, iguales = v.iguales, distintos = v.distintos };
                default:
                    return RespaldoRostros.Restaurar(r, archivo, ids, reemplazar, (h, t) => Latir());
            }
        }
        finally { MarcarCopia(d.DeviceId, d.DeviceId, false); }
    }

    /// <summary>Copia (todos los usuarios con rostro, y opcionalmente los que no, como alta) desde un
    /// reloj principal hacia VARIOS relojes BioStar 2, uno por uno. Escribe el progreso en el camino.
    /// Si el usuario detiene uno, se sigue con el siguiente.</summary>
    public void CopiarVarios(long origenId, IList<long> destinos, bool reemplazar, bool incluirSinRostro, string? progresoPath, bool borrarDestino = false)
    {
        reemplazadosLote = 0;
        detenidosLote.Clear();
        int n = destinos.Count;
        for (int i = 0; i < n; i++)
        {
            bool ultimo = i == n - 1;
            string lote = $"Reloj {i + 1} de {n}";
            try
            {
                CopiarRostros(origenId, destinos[i], null, reemplazar, progresoPath, incluirSinRostro, marcarFin: ultimo, lote: lote, borrarDestino: borrarDestino);
            }
            catch (Exception ex)
            {
                Console.Error.WriteLine($"ERROR en destino {destinos[i]}: {ex.Message}");
                // seguimos con los demás relojes
            }
        }
    }

    static Reloj Conectar2(Dispositivo d)
    {
        // a veces el reloj rechaza la primera conexión (está atendiendo a otro): se reintenta
        Reloj r;
        for (int intento = 1; ; intento++)
        {
            try { r = new Reloj(d.Ip, (ushort)d.Puerto); break; }
            catch (InvalidOperationException) when (intento < 3) { Thread.Sleep(3000); }
        }
        if (r.DeviceId != d.DeviceId)
        {
            r.Dispose();
            throw new InvalidOperationException($"En {d.Ip} respondió el reloj {r.DeviceId}, se esperaba {d.DeviceId}.");
        }
        return r;
    }

    static Reloj1 Conectar1(Dispositivo d)
    {
        var r = new Reloj1(d.Ip, d.Puerto);
        if (r.DeviceId != d.DeviceId)
        {
            r.Dispose();
            throw new InvalidOperationException($"En {d.Ip} respondió el reloj {r.DeviceId}, se esperaba {d.DeviceId}.");
        }
        return r;
    }

    int Descargar(Dispositivo d) => d.Sdk switch
    {
        "BS1" => DescargarBS1(d),
        "HV"  => DescargarHV(d),
        "AN"  => DescargarAN(d),
        "ZK"  => DescargarZK(d),
        _     => DescargarBS2(d),
    };

    int DescargarBS2(Dispositivo d)
    {
        var tz = TimeZoneInfo.FindSystemTimeZoneById(d.ZonaHoraria);
        using var reloj = Conectar2(d);

        // Al borrar el registro desde el sistema (Borrar) se mueve eventoIdBase y el cursor
        // vuelve a 0, así que no importa si el reloj reinicia su numeración.
        int total = 0;
        foreach (var lote in reloj.LeerEventos((uint)d.UltimoEventoId))
            total += GuardarLoteBS2(d, lote, tz);
        return total;
    }

    /// <summary>Guarda un lote de eventos BS2 (id + eventoIdBase) y avanza el cursor al último id del reloj.</summary>
    int GuardarLoteBS2(Dispositivo d, List<Sdk.BS2Event> lote, TimeZoneInfo tz)
    {
        var tabla = NuevaTabla();
        var limite = LimiteFuturo();
        int futuros = 0;
        foreach (var e in lote)
        {
            var utc = Sdk.Fecha(e);
            var local = TimeZoneInfo.ConvertTimeFromUtc(DateTime.SpecifyKind(utc, DateTimeKind.Utc), tz);
            if (local > limite) { futuros++; continue; }
            tabla.Rows.Add(d.DeviceId, d.EventoIdBase + e.id, utc, local,
                Sdk.UserId(e), (int)e.code, Sdk.EsChecadaValida(e.code));
        }
        if (futuros > 0)
            Console.WriteLine($"{DateTime.Now:yyyy-MM-dd HH:mm:ss} AVISO {d.Descripcion}: se ignoraron {futuros} evento(s) con fecha futura (revisa la hora del reloj).");
        // el cursor avanza al último id del lote aunque se hayan ignorado eventos
        return Guardar(tabla, d.DeviceId, lote[^1].id);
    }

    /// <summary>
    /// FaceStation (BioStar 1): no hay id de evento, se lee todo el log y se guardan
    /// los eventos desde el segundo del último descargado (la PK descarta los repetidos).
    /// </summary>
    int DescargarBS1(Dispositivo d)
    {
        using var reloj = Conectar1(d);

        uint desde = Evento1.FechaDeId(d.UltimoEventoId);
        // Si el cursor quedó en el futuro (el reloj tuvo mal la fecha) se relee todo el log
        if (DateTime.UnixEpoch.AddSeconds(desde) > LimiteFuturo()) desde = 0;
        return GuardarLocales(d, reloj.LeerEventos().Where(e => e.Fecha >= desde).ToList());
    }

    /// <summary>FaceGo / Hanvon: se piden las checadas desde el segundo de la última descargada.</summary>
    int DescargarHV(Dispositivo d)
    {
        var desde = DateTime.UnixEpoch.AddSeconds(Evento1.FechaDeId(d.UltimoEventoId));
        if (d.UltimoEventoId == 0 || desde > LimiteFuturo()) desde = new DateTime(2000, 1, 1);
        var (devId, eventos) = RelojHanvon.LeerEventos(d.Ip, d.Puerto, desde);
        if (devId != "" && devId != d.DeviceId.ToString())
            throw new InvalidOperationException($"En {d.Ip} respondió el reloj {devId}, se esperaba {d.DeviceId}.");
        return GuardarLocales(d, eventos);
    }

    /// <summary>
    /// Anviz (gasolineras): el reloj no da id de evento ni deja pedir desde una fecha; se leen todas
    /// y se guardan desde el segundo de la última descargada (la PK descarta las repetidas).
    /// Todos sus registros son checadas (no tiene eventos de puerta).
    /// </summary>
    int DescargarAN(Dispositivo d)
    {
        var desde = Evento1.FechaDeId(d.UltimoEventoId);
        if (DateTime.UnixEpoch.AddSeconds(desde) > LimiteFuturo()) desde = 0;
        // Lectura continua (RelojDispositivo.lecturaContinua = 1, relojes con mucho historial como el W2 de IBF):
        // el reloj recuerda hasta dónde se leyó aunque se cierre la conexión, así que cada vuelta pide
        // "continuar" y solo recibe lo nuevo. Una vez al día (primera vuelta después de la 1:00) se lee todo
        // por si CrossChex o un reinicio movieron esa posición; la PK descarta lo ya guardado.
        var (continua, ultCompleta) = LecturaContinuaAN(d.DeviceId);
        bool completa = !continua || ultCompleta == null || (ultCompleta.Value.Date < DateTime.Today && DateTime.Now.Hour >= 1);
        var eventos = RelojAnviz.LeerEventos(d.Ip, d.Puerto, d.DeviceId, continuar: !completa).Where(e => e.Fecha >= desde).ToList();
        int guardados = GuardarLocales(d, eventos, e => e.Usuario != 0);
        if (continua && completa) MarcarLecturaCompletaAN(d.DeviceId);
        if (continua) Console.WriteLine($"  {(completa ? "lectura completa" : "lectura continua")}: {eventos.Count} registros");
        return guardados;
    }

    (bool continua, DateTime? ultimaCompleta) LecturaContinuaAN(long deviceId)
    {
        using var cn = Abrir();
        using var cmd = new SqlCommand(
            "IF COL_LENGTH('dbo.RelojDispositivo', 'lecturaContinua') IS NOT NULL " +
            "  EXEC sp_executesql N'SELECT lecturaContinua, ultimaLecturaCompleta FROM dbo.RelojDispositivo WHERE deviceId = @id', N'@id BIGINT', @id = @id", cn);
        cmd.Parameters.Add("@id", SqlDbType.BigInt).Value = deviceId;
        using var rd = cmd.ExecuteReader();
        if (!rd.Read()) return (false, null);
        return (!rd.IsDBNull(0) && rd.GetBoolean(0), rd.IsDBNull(1) ? null : rd.GetDateTime(1));
    }

    void MarcarLecturaCompletaAN(long deviceId)
    {
        using var cn = Abrir();
        using var cmd = new SqlCommand("UPDATE dbo.RelojDispositivo SET ultimaLecturaCompleta = GETDATE() WHERE deviceId = @id", cn);
        cmd.Parameters.Add("@id", SqlDbType.BigInt).Value = deviceId;
        cmd.ExecuteNonQuery();
    }

    /// <summary>ZKTeco: se lee todo el registro del reloj (no se borra) y se guarda desde el segundo de la última descargada.</summary>
    int DescargarZK(Dispositivo d)
    {
        var desde = Evento1.FechaDeId(d.UltimoEventoId);
        if (DateTime.UnixEpoch.AddSeconds(desde) > LimiteFuturo()) desde = 0;
        var eventos = RelojZK.LeerEventos(d.Ip, d.Puerto, d.DeviceId).Where(e => e.Fecha >= desde).ToList();
        return GuardarLocales(d, eventos, e => e.Usuario != 0);
    }

    /// <summary>Guarda eventos cuya fecha ya viene en hora local (BioStar 1, Hanvon, Anviz y ZKTeco).</summary>
    int GuardarLocales(Dispositivo d, List<Evento1> nuevos, Func<Evento1, bool>? esChecada = null)
    {
        // Eventos con fecha futura (el reloj tuvo mal la hora) no se guardan: el cursor se arma
        // con la fecha y uno en el futuro dejaría de bajar todo lo demás.
        var limite = LimiteFuturo();
        int futuros = nuevos.RemoveAll(e => e.FechaLocal > limite);
        if (futuros > 0)
            Console.WriteLine($"{DateTime.Now:yyyy-MM-dd HH:mm:ss} AVISO {d.Descripcion}: se ignoraron {futuros} evento(s) con fecha futura (revisa la hora del reloj).");
        if (nuevos.Count == 0) return 0;
        var tz = TimeZoneInfo.FindSystemTimeZoneById(d.ZonaHoraria);

        var tabla = NuevaTabla();
        foreach (var e in nuevos)
        {
            var local = e.FechaLocal;
            tabla.Rows.Add(d.DeviceId, e.Id, TimeZoneInfo.ConvertTimeToUtc(DateTime.SpecifyKind(local, DateTimeKind.Unspecified), tz),
                local, e.Usuario == 0 ? "" : e.Usuario.ToString(), (int)e.Evento,
                esChecada != null ? esChecada(e) : Sdk1.EsChecadaValida(e.Evento) && e.Usuario != 0);
        }
        return Guardar(tabla, d.DeviceId, nuevos.Max(e => e.Id));
    }

    /// <summary>Ninguna checada puede ser posterior a ahora (10 min de margen por diferencia de relojes).</summary>
    static DateTime LimiteFuturo() => DateTime.Now.AddMinutes(10);

    static DataTable NuevaTabla()
    {
        var tabla = new DataTable();
        tabla.Columns.Add("deviceId", typeof(long));
        tabla.Columns.Add("eventoId", typeof(long));
        tabla.Columns.Add("fechahoraUtc", typeof(DateTime));
        tabla.Columns.Add("fechahora", typeof(DateTime));
        tabla.Columns.Add("usuarioid", typeof(string));
        tabla.Columns.Add("code", typeof(int));
        tabla.Columns.Add("esChecada", typeof(bool));
        return tabla;
    }

    /// <summary>Inserta el lote (sin duplicar) y avanza ultimoEventoId en la misma transacción.</summary>
    int Guardar(DataTable tabla, long deviceId, long ultimoId)
    {
        using var cn = Abrir();
        using var tx = cn.BeginTransaction();

        new SqlCommand(
            "CREATE TABLE #Lote (deviceId BIGINT, eventoId BIGINT, fechahoraUtc DATETIME2(0), fechahora DATETIME2(0), " +
            "usuarioid VARCHAR(32), code INT, esChecada BIT)", cn, tx).ExecuteNonQuery();

        using (var bulk = new SqlBulkCopy(cn, SqlBulkCopyOptions.Default, tx) { DestinationTableName = "#Lote" })
            bulk.WriteToServer(tabla);

        using var cmd = new SqlCommand(@"
            INSERT INTO dbo.RelojEvento (deviceId, eventoId, fechahoraUtc, fechahora, usuarioid, code, esChecada)
            SELECT DISTINCT l.deviceId, l.eventoId, l.fechahoraUtc, l.fechahora, l.usuarioid, l.code, l.esChecada
            FROM #Lote l
            WHERE NOT EXISTS (SELECT 1 FROM dbo.RelojEvento e WHERE e.deviceId = l.deviceId AND e.eventoId = l.eventoId);
            DECLARE @n INT = @@ROWCOUNT;
            UPDATE dbo.RelojDispositivo SET ultimoEventoId = @ultimo WHERE deviceId = @deviceId;
            SELECT @n;", cn, tx);
        cmd.Parameters.Add("@ultimo", SqlDbType.BigInt).Value = (long)ultimoId;
        cmd.Parameters.Add("@deviceId", SqlDbType.BigInt).Value = deviceId;
        int n = (int)cmd.ExecuteScalar()!;
        tx.Commit();
        return n;
    }

    DateTime HoraServidor()
    {
        using var cn = Abrir();
        return (DateTime)new SqlCommand("SELECT GETDATE()", cn).ExecuteScalar()!;
    }

    /// <summary>
    /// Guarda el resultado de la descarga. Si fue exitosa, cuenta las checadas que
    /// entraron desde <paramref name="inicio"/> (hora del servidor) y las deja en ultimasChecadas.
    /// </summary>
    int ActualizarEstado(long deviceId, string? error, DateTime? inicio)
    {
        using var cn = Abrir();
        using var cmd = new SqlCommand(@"
            DECLARE @checadas INT = NULL;
            IF @inicio IS NOT NULL
                SELECT @checadas = COUNT(*) FROM dbo.RelojEvento
                WHERE deviceId = @deviceId AND esChecada = 1 AND fechaDescarga >= @inicio;
            UPDATE dbo.RelojDispositivo
            SET ultimaDescarga  = CASE WHEN @error IS NULL THEN GETDATE() ELSE ultimaDescarga END,
                ultimasChecadas = CASE WHEN @error IS NULL THEN @checadas ELSE ultimasChecadas END,
                ultimaDescargaInicio = CASE WHEN @error IS NULL THEN @inicio ELSE ultimaDescargaInicio END,
                ultimoError     = @error
            WHERE deviceId = @deviceId;
            SELECT ISNULL(@checadas, 0);", cn);
        cmd.Parameters.Add("@error", SqlDbType.VarChar, -1).Value = (object?)error ?? DBNull.Value;
        cmd.Parameters.Add("@deviceId", SqlDbType.BigInt).Value = deviceId;
        cmd.Parameters.Add("@inicio", SqlDbType.DateTime).Value = (object?)inicio ?? DBNull.Value;
        return (int)cmd.ExecuteScalar()!;
    }

    (int insertadas, int yaExistian, int repetidos) Procesar(long? deviceId)
    {
        using var cn = Abrir();
        using var cmd = new SqlCommand("dbo.ProcesaChecadasReloj", cn) { CommandType = CommandType.StoredProcedure, CommandTimeout = 600 };
        cmd.Parameters.Add("@deviceId", SqlDbType.BigInt).Value = (object?)deviceId ?? DBNull.Value;
        using var rd = cmd.ExecuteReader();
        // trg_checadas regresa un SELECT por cada INSERT; el resumen es el último result set
        (int, int, int) r = default;
        do
        {
            if (rd.FieldCount == 3 && rd.GetName(0) == "insertadas" && rd.Read())
                r = (rd.GetInt32(0), rd.GetInt32(1), rd.GetInt32(2));
        } while (rd.NextResult());
        return r;
    }

    SqlConnection Abrir()
    {
        // Se presenta como "RelojSync" para que la bitácora / historial de checadas digan quién hizo el cambio
        var cb = new SqlConnectionStringBuilder(conexion);
        if (string.IsNullOrEmpty(cb.ApplicationName) || cb.ApplicationName.StartsWith("Core Microsoft SqlClient", StringComparison.Ordinal))
            cb.ApplicationName = "RelojSync";
        var cn = new SqlConnection(cb.ConnectionString);
        cn.Open();
        return cn;
    }

    static void Log(string msg) => Console.WriteLine($"{DateTime.Now:yyyy-MM-dd HH:mm:ss} {msg}");
}
