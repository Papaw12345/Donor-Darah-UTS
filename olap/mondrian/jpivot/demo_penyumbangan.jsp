<%@ page session="true" contentType="text/html; charset=UTF-8" %>
<%@ taglib uri="http://www.tonbeller.com/jpivot" prefix="jp" %>
<%@ taglib prefix="c" uri="http://java.sun.com/jstl/core" %>
<jp:mondrianQuery id="query01" dataSource="jdbc/UddDwDemo" catalogUri="/WEB-INF/queries/udd_dw_demo.xml">
select {[Measures].[Donasi Berhasil], [Measures].[Pendonor Unik Berhasil], [Measures].[Volume mL]} on columns, {[Waktu].[Semua Waktu]} on rows from [Penyumbangan]
</jp:mondrianQuery>
<c:set var="title01" scope="session">Penyumbangan Darah menurut Waktu dan Golongan (data sintetis)</c:set>
