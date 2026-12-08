<%@ page session="true" contentType="text/html; charset=UTF-8" %>
<%@ taglib uri="http://www.tonbeller.com/jpivot" prefix="jp" %>
<%@ taglib prefix="c" uri="http://java.sun.com/jstl/core" %>
<jp:mondrianQuery id="query01" dataSource="jdbc/UddDwDemo" catalogUri="/WEB-INF/queries/udd_dw_demo.xml">
select {[Measures].[Jumlah Unit], [Measures].[Didistribusikan], [Measures].[Kedaluwarsa], [Measures].[Tidak Lulus Pelulusan], [Measures].[Persen Kedaluwarsa]} on columns, {[Komponen].[Semua Komponen]} on rows from [Unit Darah]
</jp:mondrianQuery>
<c:set var="title01" scope="session">Unit Darah: Status Unit menurut Komponen, Golongan, dan Waktu (data sintetis)</c:set>
