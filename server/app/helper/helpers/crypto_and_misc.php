<?php

if (!function_exists('check')) {
    function check()
    {
        $guards = array_keys(config('auth.guards'));

        foreach ($guards as $guard) {
            if (auth()->guard($guard)->check()) {
                return auth()->guard($guard);
            }
        }
    }
}

if (!function_exists('checkStoredProcedureExists')) {
    function checkStoredProcedureExists($procedureName)
    {
        $databaseName = config('database.connections.mysql.database'); // Get the database name from the environment file

        $result = \DB::select(
            'SELECT COUNT(*) as count
        FROM information_schema.ROUTINES
        WHERE ROUTINE_TYPE = ?
        AND ROUTINE_SCHEMA = ?
        AND ROUTINE_NAME = ?',
            ['PROCEDURE', $databaseName, $procedureName]
        );

        return $result[0]->count > 0;
    }


}

