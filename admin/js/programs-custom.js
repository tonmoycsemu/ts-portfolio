// programs-custom.js
// Edit + Delete modal data binding (Bootstrap 4, jQuery required)

(function () {

  // ===============================
  // EDIT MODAL : fill data on open
  // ===============================
  $('#programIntroEditModal').on('show.bs.modal', function (event) {

    var button = $(event.relatedTarget); // clicked edit button

    var id     = button.data('id') || '';
    var type   = button.data('program_type') || '';
    var title  = button.data('title') || '';
    var desc   = button.data('desc') || '';
    var status = button.data('status') || 'active';

    var modal = $(this);

    modal.find('input[name="intro_id"]').val(id);
    modal.find('select[name="program_type"]').val(type);
    modal.find('input[name="title"]').val(title);
    modal.find('textarea[name="description"]').val(desc);
    modal.find('select[name="status"]').val(status);
  });


  // ===============================
  // DELETE MODAL : set hidden id
  // ===============================
  $('#programIntroDeleteModal').on('show.bs.modal', function (event) {

    var button = $(event.relatedTarget);
    var id = button.data('id') || '';

    $(this).find('input[name="intro_id"]').val(id);
  });


  // ===============================
  // (OPTIONAL) Debug helper
  // ===============================
  // Uncomment this if you want to confirm JS is loaded
  /*
  console.log("programs-custom.js loaded successfully");
  */

})();
