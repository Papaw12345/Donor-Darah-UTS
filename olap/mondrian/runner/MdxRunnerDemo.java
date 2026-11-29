import java.io.*;
import java.nio.charset.StandardCharsets;
import java.nio.file.*;
import java.util.*;

/**
 * Menjalankan MDX PoC memakai engine Mondrian dari classpath (3.5 webapp atau 3.14 Workbench) lewat API mondrian.olap.
 * Kredensial dibaca dari berkas .cnf PoC dan TIDAK pernah dicetak. Akun: udd_dw_reader (SELECT-only udd_dw_demo).
 * Argumen: <katalog.xml> <reader.cnf> <berkas.mdx> <keluaran.txt>
 */
public class MdxRunnerDemo {
    public static void main(String[] a) throws Exception {
        Map<String, String> cnf = new HashMap<>();
        for (String l : Files.readAllLines(Paths.get(a[1]))) { int i = l.indexOf('='); if (i > 0) cnf.put(l.substring(0, i).trim(), l.substring(i + 1).trim()); }
        String catalog = new File(a[0]).toURI().toString();
        String jdbc = "jdbc:mysql://" + cnf.get("host") + ":" + cnf.get("port") + "/" + cnf.get("database") + "?sslMode=REQUIRED&connectionTimeZone=%2B07:00";
        String cs = "Provider=mondrian;Jdbc=" + jdbc + ";JdbcUser=" + cnf.get("user") + ";JdbcPassword=" + cnf.get("password")
                  + ";Catalog=" + catalog + ";JdbcDrivers=com.mysql.cj.jdbc.Driver";
        String all = new String(Files.readAllBytes(Paths.get(a[2])), StandardCharsets.UTF_8);
        try (PrintWriter out = new PrintWriter(new OutputStreamWriter(new FileOutputStream(a[3]), StandardCharsets.UTF_8))) {
            mondrian.olap.Connection conn = mondrian.olap.DriverManager.getConnection(cs, null);
            String ver;
            try { ver = mondrian.olap.MondrianServer.forConnection(conn).getVersion().getVersionString(); } catch (Throwable t) { ver = "tidak terbaca: " + t; }
            out.println("ENGINE Mondrian versi: " + ver + " | java.version=" + System.getProperty("java.version") + " | user DB=" + cnf.get("user"));
            for (String block : all.split("(?m)^### ")) {
                if (block.trim().isEmpty()) continue;
                int nl = block.indexOf('\n');
                String head = block.substring(0, nl).trim(), mdx = block.substring(nl + 1).trim();
                out.println("\n=== " + head);
                out.println(mdx);
                out.println("--- hasil:");
                try {
                    mondrian.olap.Query q = conn.parseQuery(mdx);
                    mondrian.olap.Result r = conn.execute(q);
                    StringWriter sw = new StringWriter(); r.print(new PrintWriter(sw)); out.println(sw.toString().trim());
                } catch (Throwable t) {
                    Throwable c = t; StringBuilder sb = new StringBuilder("ERROR: ");
                    while (c != null) { sb.append(c.getClass().getSimpleName()).append(": ").append(c.getMessage()).append(" | "); c = c.getCause(); }
                    out.println(sb.toString().replace(cnf.get("password"), "***"));
                }
                out.flush();
            }
            conn.close();
        }
    }
}
