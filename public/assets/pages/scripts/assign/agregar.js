function agregar() {
    var contador = document.getElementById("contador").value;
    var seleccion = document.getElementById("horario" + contador).value;
    contador++;
    var nameDiv = "div" + contador;
    var div = '<div class="form-group ' + nameDiv + '"><label class="col-lg-3 control-label requerido">Horario:</label><div class="col-lg-4"><select class="js-example-basic-multiple" name="horario' + contador + '" id="horario' + contador + '" required>';
    div += '<option value=""></option>';

    $.ajax({
        type: 'get',
        url: routeScheduleTemplate,
        dataType: 'json',
        success: function(data) {
            for (var i = 0; data.length > i; i++) {
                var sel = (data[i].id == seleccion) ? ' selected' : '';
                div += '<option' + sel + ' value="' + data[i].id + '">' + data[i].name + '</option>';
            }
            div += '</select></div><label class="col-lg-2 control-label requerido">Orden:</label><div class="col-lg-1"><input type="number" name="orden' + contador + '" id="orden' + contador + '" value="' + contador + '" style="width:70%" required></div></div>';

            $('.box-body').append(div);
            $('.js-example-basic-multiple').select2();
            $('#orden1').removeAttr('disabled');
            document.getElementById("contador").value = contador;
        },
        error: function() {
            swal("Error", "No se pudieron cargar los horarios, intente de nuevo", "error");
        }
    });
}