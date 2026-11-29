<%@ page session="true" contentType="text/html; charset=UTF-8" %>
<%@ taglib uri="http://www.tonbeller.com/jpivot" prefix="jp" %>
<%@ taglib prefix="c" uri="http://java.sun.com/jstl/core" %>
<jp:mondrianQuery id="query01" dataSource="jdbc/UddDwDemo" catalogUri="/WEB-INF/queries/udd_dw_demo.xml">
select {[Measures].[Stok Akhir Periode], [Measures].[Rata-rata Stok Harian]} on columns, {[Komponen].[Komponen].Members} on rows from [Persediaan Harian] where ([Waktu].[2026].[Q4].[Oktober])
</jp:mondrianQuery>
<c:set var="title01" scope="session">Persediaan Darah Oktober 2026, dihitung dari riwayat unit darah (data sintetis)</c:set>
