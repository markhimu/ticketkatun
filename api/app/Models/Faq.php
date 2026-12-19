<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Faq extends Model
{
    protected $fillable = ['question_bn', 'question_en', 'answer_bn', 'answer_en', 'group', 'sort'];
}
