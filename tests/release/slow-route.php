
// The old HTTP request must finish on the old Nginx worker during reload.
Illuminate\Support\Facades\Route::get('/release-lab-slow', function () {
    file_put_contents('/lab/slow-'.getenv('SCP_RELEASE'), 'entered');
    sleep(4);

    return response('finished '.getenv('SCP_RELEASE'));
});
