(function($) {
    "use strict";

    const url = 'ajax/diagnosticos_ajax.php';
    let espera, pedido = 0;

    $(document).ready(function() {
        listar();
        $("#filtroEstadoDiagnostico").on("change", listar);
        $("#buscarDiagnostico").on("input", function() {
            clearTimeout(espera);
            espera = setTimeout(listar, 350);
        });

        $("#btnNuevoDiagnostico").on("click", function() { abrir({ version: 'CIE-10' }); });

        $("#formDiagnostico").on("submit", function(e) {
            e.preventDefault();
            $.post(url, $(this).serialize() + "&action=guardar", function(res) {
                if (res.status === "success") {
                    $("#modalDiagnostico").modal("hide");
                    Swal.fire('¡Éxito!', 'Diagnóstico guardado', 'success');
                    listar();
                } else {
                    Swal.fire('Error', res.message || 'No se pudo guardar', 'error');
                }
            });
        });
    });

    function listar() {
        const turno = ++pedido;   // si llega tarde la respuesta de una búsqueda anterior, se descarta
        $.get(url, { action: 'listar', buscar: $("#buscarDiagnostico").val(), estado: $("#filtroEstadoDiagnostico").val() }, function(res) {
            if (turno !== pedido) return;
            const filas = res.filas || [];
            let html = '';
            filas.forEach(d => {
                const id = Number(d.id), activo = Number(d.estado) === 1;
                html += `<tr>
                    <td><b>${esc(d.codigo_cie)}</b></td>
                    <td>${esc(d.descripcion)}</td>
                    <td>${esc(d.version)}</td>
                    <td><span class="badge badge-${activo ? 'success' : 'secondary'}">${activo ? 'Activo' : 'Inactivo'}</span></td>
                    <td class="text-center text-nowrap">
                        <button class="btn btn-warning btn-sm" title="Editar" onclick="editarDiagnostico(${id})"><i class="fa fa-edit"></i></button>
                        <button class="btn btn-${activo ? 'danger' : 'success'} btn-sm" title="${activo ? 'Desactivar' : 'Reactivar'}" onclick="estadoDiagnostico(${id}, ${activo ? 0 : 1})"><i class="fa fa-${activo ? 'ban' : 'check'}"></i></button>
                    </td>
                </tr>`;
            });
            $("#resumenDiagnosticos").text(Number(res.total) > filas.length
                ? `Se muestran los primeros ${filas.length} de ${Number(res.total).toLocaleString('es-CO')}. Escribe en Buscar para encontrar los demás.`
                : `${filas.length} diagnóstico(s)`);
            pintarTabla("#tablaDiagnosticos", html, { searching: false });
        });
    }

    function abrir(d) {
        $("#idDiagnostico").val(d.id || '');
        $("#version").val(d.version === 'CIE-11' ? 'CIE-11' : 'CIE-10');
        $("#codigo_cie").val(d.codigo_cie || '').prop("readonly", !!d.usado);
        $("#avisoCodigoUsado").toggle(!!d.usado);
        $("#descripcion").val(d.descripcion || '');
        $("#tituloModalDiagnostico").text(d.id ? 'Editar diagnóstico ' + d.codigo_cie : 'Nuevo diagnóstico');
        $("#modalDiagnostico").modal("show");
    }

    window.editarDiagnostico = function(id) {
        $.post(url, { action: 'obtener', id: id }, abrir);
    };

    window.estadoDiagnostico = function(id, estado) {
        Swal.fire({
            title: estado ? '¿Reactivar el diagnóstico?' : '¿Desactivar el diagnóstico?',
            text: estado ? 'Todas las clínicas podrán elegirlo de nuevo.' : 'Ninguna clínica podrá elegirlo. Las historias donde se usó no cambian.',
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: estado ? 'Sí, reactivar' : 'Sí, desactivar',
            cancelButtonText: 'Cancelar'
        }).then((r) => {
            if (!r.isConfirmed) return;
            $.post(url, { action: 'cambiar_estado', id: id, estado: estado }, function(res) {
                if (res.status !== 'success') Swal.fire('Error', res.message || 'No se pudo cambiar', 'error');
                listar();
            });
        });
    };
})(jQuery);
