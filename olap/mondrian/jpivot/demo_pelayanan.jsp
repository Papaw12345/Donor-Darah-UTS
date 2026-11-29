<%@ page session="true" contentType="text/html; charset=UTF-8" %>
<%@ taglib uri="http://www.tonbeller.com/jpivot" prefix="jp" %>
<%@ taglib prefix="c" uri="http://java.sun.com/jstl/core" %>
<jp:mondrianQuery id="query01" dataSource="jdbc/UddDwDemo" catalogUri="/WEB-INF/queries/udd_dw_demo.xml">
select {[Measures].[Jumlah Pemesanan], [Measures].[Pendonor Unik Memesan], [Measures].[Check-in], [Measures].[Penyumbangan Berhasil]} on columns, {[Wilayah].[Semua Wilayah]} on rows from [Pelayanan Donor]
</jp:mondrianQuery>
<c:set var="title01" scope="session">Pelayanan Donor menurut Wilayah Domisili (data sintetis)</c:set>
