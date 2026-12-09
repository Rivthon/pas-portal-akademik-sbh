<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LmsQuizSoal extends Model
{
    protected $table = 'lms_quiz_soal';

    protected $primaryKey = 'soal_id';

    protected $fillable = ['quiz_id', 'tipe', 'pertanyaan', 'opsi', 'kunci_jawaban', 'bobot', 'urutan', 'wajib_berkas'];

    protected $casts = ['opsi' => 'array', 'bobot' => 'decimal:2', 'wajib_berkas' => 'boolean'];

    public const BERKAS_RULE = 'file|max:10240|mimes:pdf,doc,docx,ppt,pptx,xls,xlsx,jpg,jpeg,png,webp';

    public const BERKAS_ACCEPT = '.pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.jpg,.jpeg,.png,.webp';

    public function quiz()
    {
        return $this->belongsTo(LmsQuiz::class, 'quiz_id');
    }

    public function jawaban()
    {
        return $this->hasMany(LmsQuizJawaban::class, 'soal_id');
    }
}
