(function($) {
    "use strict";

    // Nombres cortos de los módulos para la tabla (claves de includes/clinicas.php)
    const MODULOS = { farmacia: 'Farmacia', inventario: 'Inventario', rips: 'RIPS', factura_electronica: 'Factura electrónica' };
    const MODOS = { mixto: 'Particular y EPS', particular: 'Solo particular', eps: 'Solo EPS' };

    $(document).ready(function() {
        listarClinicas();
        $("#filtroEstadoClinica").on("change", listarClinicas);
        $("#plan_contratado").on("change", mostrarLimitesPlan);

        $("#formClinica").off("submit").on("submit", function(e) {
            e.preventDefault();
            let btn = $(this).find("button[type='submit']");
            btn.prop("disabled", true).html('<i class="fa fa-spinner fa-spin"></i> Guardando...');

            let datos = $(this).serialize() + "&action=guardar";

            $.ajax({
                url: 'ajax/membresias_ajax.php',
                type: 'POST',
                data: datos,
                success: function(res) {
                    if (res.status === "success") {
                        if (res.nueva) {
                            mostrarEnlaceAcceso('Clínica creada', res);
                        } else if (res.aviso) {
                            Swal.fire('Guardada con aviso', res.aviso, 'warning');
                        } else {
                            Swal.fire('¡Éxito!', 'Clínica guardada correctamente', 'success');
                        }
                        $('#modalClinica').modal('hide');
                        listarClinicas();
                        $("#formClinica")[0].reset();
                    } else {
                        Swal.fire('Error', res.message, 'error');
                    }
                },
                complete: function() {
                    btn.prop("disabled", false).html('<i class="fa fa-save"></i> Guardar Clínica');
                }
            });
        });
    });

    // El límite del plan elegido se ve como texto de ayuda en los campos vacíos
    function mostrarLimitesPlan() {
        const plan = $("#plan_contratado option:selected");
        $("#limite_medicos").attr("placeholder", "Plan: " + plan.data("medicos"));
        $("#limite_usuarios").attr("placeholder", "Plan: " + plan.data("usuarios"));
    }

    // Uso frente al límite; en rojo si lo supera. El asterisco indica un límite propio de la clínica
    function cupo(nombre, usados, limite, propio) {
        usados = Number(usados);
        const marca = propio === null ? '' : '<span title="Límite propio de esta clínica">*</span>';
        if (limite === null) return `${nombre}: ${usados} <span class="text-muted">/ sin límite</span>${marca}`;
        const max = Number(limite);
        const clase = usados > max ? 'text-danger font-weight-bold' : (usados === max ? 'text-warning font-weight-bold' : '');
        return `${nombre}: <span class="text-nowrap ${clase}">${usados} / ${max}${marca}</span>` + (usados > max ? ' <span class="badge badge-danger">excede</span>' : '');
    }

    window.listarClinicas = function() {
        $.get('ajax/membresias_ajax.php', { action: 'listar', estado: $("#filtroEstadoClinica").val() || '1' }, function(data) {
            let html = '';
            data.forEach(c => {
                const activa = Number(c.estado) === 1;
                const botonEstado = activa
                    ? `<button class="btn btn-danger btn-sm" title="Suspender" onclick="cambiarEstadoClinica(${Number(c.id)}, 0)"><i class="fa fa-ban"></i></button>`
                    : `<button class="btn btn-success btn-sm" title="Reactivar" onclick="cambiarEstadoClinica(${Number(c.id)}, 1)"><i class="fa fa-check"></i></button>`;
                let badgePlan = (c.plan_contratado == 'Alto') ? 'badge-danger' : (c.plan_contratado == 'Medio' ? 'badge-warning' : 'badge-info');
                const apagados = (c.modulos_inactivos || '').split(',').filter(m => MODULOS[m]).map(m => MODULOS[m]);
                const dias = c.dias === null ? null : Number(c.dias);
                const vence = dias === null ? '<span class="badge badge-secondary">Sin fecha</span>'
                    : dias < 0 ? '<span class="badge badge-danger">Vencida: sin acceso</span>'
                    : dias <= 30 ? `<span class="badge badge-warning">${dias === 0 ? 'Vence hoy' : 'Faltan ' + dias + ' día(s)'}</span>` : '';
                html += `<tr class="${activa ? '' : 'text-muted'}">
                    <td><b>${esc(c.nit_empresa)}</b><br>${esc(c.nombre_clinica)}${activa ? '' : ' <span class="badge badge-secondary">Suspendida</span>'}</td>
                    <td>${esc(c.representante_legal)}</td>
                    <td><span class="badge ${badgePlan}">${esc(c.plan_nombre || c.plan_contratado)}</span></td>
                    <td data-order="${Number(c.medicos) + Number(c.usuarios)}"><small>${cupo('Médicos', c.medicos, c.limite_med, c.limite_medicos)}<br>${cupo('Usuarios', c.usuarios, c.limite_usu, c.limite_usuarios)}</small></td>
                    <td><small>${esc(MODOS[c.modo_facturacion] || c.modo_facturacion)}${apagados.length ? '<br><span class="text-muted">Sin: ' + apagados.join(', ') + '</span>' : ''}</small></td>
                    <td data-order="${esc(c.fecha_vencimiento || '')}"><small>${esc(c.fecha_vencimiento || '—')}</small><br>${vence}</td>
                    <td class="text-center text-nowrap">
                        <button class="btn btn-warning btn-sm" title="Editar" onclick="editarClinica(${Number(c.id)})"><i class="fa fa-edit"></i></button>
                        <button class="btn btn-primary btn-sm" title="Renovar" onclick="renovarClinica(${Number(c.id)})"><i class="fa fa-calendar-plus-o"></i></button>
                        <a class="btn btn-info btn-sm" title="Usuarios de la clínica" href="usuarios_clinicas.php?clinica=${Number(c.id)}"><i class="fa fa-users"></i></a>
                        ${botonEstado}
                    </td>
                </tr>`;
            });
            pintarTabla("#tablaClinicas", html, { exportar: { archivo: "clinicas", titulo: "Clínicas", sinUltimaColumna: true } });
        });
    }

    window.editarClinica = function(id) {
        $.post('ajax/membresias_ajax.php', { action: 'obtener', id: id }, function(c) {
            $("#idCliente").val(c.id);
            $("#nit_empresa").val(c.nit_empresa);
            $("#nombre_clinica").val(c.nombre_clinica);
            $("#representante_legal").val(c.representante_legal);
            $("#telefono").val(c.telefono);
            $("#email_contacto").val(c.email_contacto);
            $("#plan_contratado").val(c.plan_contratado);
            $("#fecha_activacion").val(c.fecha_activacion);
            $("#fecha_vencimiento").val(c.fecha_vencimiento);
            $("#limite_medicos").val(c.limite_medicos);
            $("#limite_usuarios").val(c.limite_usuarios);
            mostrarLimitesPlan();
            $("#modo_facturacion").val(c.modo_facturacion);
            const apagados = (c.modulos_inactivos || '').split(',');
            $("input[name='modulos[]']").each(function() { this.checked = !apagados.includes(this.value); });
            mostrarAlta(false);
            $(".modal-title").text("Editar Clínica: " + c.nombre_clinica);
            $("#modalClinica").modal("show");
        });
    }

    // La sede y el administrador solo se piden al crear; deshabilitados no se envían ni se validan
    function mostrarAlta(ver) {
        $("#bloqueAlta").prop("disabled", !ver).toggle(ver);
    }

    window.renovarClinica = function(id) {
        Swal.fire({
            title: 'Renovar membresía',
            text: 'Se suma al vencimiento actual. Si ya venció, cuenta desde hoy.',
            input: 'select',
            inputOptions: { '1': '1 mes', '3': '3 meses', '6': '6 meses', '12': '1 año' },
            inputValue: '1',
            showCancelButton: true,
            confirmButtonText: 'Renovar',
            cancelButtonText: 'Cancelar'
        }).then((r) => {
            if (!r.isConfirmed) return;
            $.post('ajax/membresias_ajax.php', { action: 'renovar', id: id, meses: r.value }, function(res) {
                if (res.status !== 'success') {
                    Swal.fire('Error', res.message || 'No se pudo renovar', 'error');
                    return;
                }
                listarClinicas();
                Swal.fire('Renovada', 'Nuevo vencimiento: ' + res.fecha, 'success');
            });
        });
    }

    window.cambiarEstadoClinica = function(id, estado) {
        const desactivar = estado === 0;
        Swal.fire({
            title: desactivar ? '¿Suspender clínica?' : '¿Reactivar clínica?',
            text: desactivar
                ? 'Todos sus usuarios quedarán sin acceso a HMS en menos de un minuto, también los que estén trabajando ahora. No se borra nada: podrás reactivarla cuando quieras.'
                : 'Sus usuarios podrán volver a entrar a HMS.',
            icon: desactivar ? 'warning' : 'question',
            showCancelButton: true,
            confirmButtonText: desactivar ? 'Sí, suspender' : 'Sí, reactivar',
            cancelButtonText: 'Cancelar'
        }).then((result) => {
            if (!result.isConfirmed) return;
            $.post('ajax/membresias_ajax.php', { action: 'cambiar_estado', id: id, estado: estado }, function(res) {
                if (res.status !== 'success') {
                    Swal.fire('Error', res.message || 'No se pudo cambiar el estado', 'error');
                    return;
                }
                listarClinicas();
                if (res.aviso) {
                    Swal.fire('Reactivada con aviso', res.aviso, 'warning');
                } else {
                    Swal.fire(desactivar ? 'Suspendida' : 'Reactivada', '', 'success');
                }
            });
        });
    }

    window.limpiarClinica = function() {
        $("#formClinica")[0].reset();
        $("#idCliente").val("");
        // Por defecto: un año desde hoy (fecha local, no UTC)
        const f = d => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
        const hoy = new Date();
        $("#fecha_activacion").val(f(hoy));
        $("#fecha_vencimiento").val(f(new Date(hoy.getFullYear() + 1, hoy.getMonth(), hoy.getDate())));
        mostrarLimitesPlan();
        mostrarAlta(true);
        $(".modal-title").text("Nueva Clínica");
    }

})(jQuery);