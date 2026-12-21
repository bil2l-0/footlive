<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;
class SetLocale {
 public function handle(Request $request, Closure $next): Response {
  $locale=$request->session()->get('locale','ar');
  if(!in_array($locale,['ar','en'],true)) $locale='ar';
  App::setLocale($locale);
  $response=$next($request);
  if($locale==='en' && str_contains((string)$response->headers->get('Content-Type'),'text/html')) {
   $map=[
    'مباريات اليوم'=>"Today's Matches",'مباريات الأمس'=>"Yesterday's Matches",'مباريات غداً'=>"Tomorrow's Matches",
    'تابع كل مباريات كرة القدم مباشرة'=>'Follow all football matches live','جميع المباريات'=>'All Matches','البطولات'=>'Competitions',
    'اختر البطولة لعرض مبارياتها'=>'Choose a competition to view its matches','مباريات البطولة'=>'Competition Matches',
    'لا توجد مباريات في هذا اليوم'=>'No matches on this day','لم تتم إضافة أي مباريات بعد. عد لاحقاً.'=>'No matches have been added yet. Please check back later.',
    'لا توجد مباريات لهذه البطولة اليوم'=>'There are no matches for this competition today','عد لاحقاً للاطلاع على المباريات القادمة.'=>'Please check back later for upcoming matches.',
    'لا توجد بطولات حالياً'=>'No competitions available','ستظهر البطولات هنا عندما تتم إضافتها.'=>'Competitions will appear here when they are added.',
    'مباشر'=>'LIVE','لم تبدأ بعد'=>'Not Started','تبدأ قريباً'=>'Starting Soon','انتهت المباراة'=>'Full Time','انتهت'=>'Finished',
    'مؤجلة'=>'Postponed','متوقفة مؤقتاً'=>'Suspended','أُلغيت المباراة'=>'Cancelled','حالة المباراة غير معروفة'=>'Unknown match status',
    'الإحصائيات'=>'Statistics','التشكيلة'=>'Lineups','الأحداث'=>'Events','معلومات المباراة'=>'Match Information',
    'مباريات أخرى في نفس البطولة'=>'Other matches in this competition','الاستحواذ'=>'Possession','التسديدات'=>'Shots',
    'التسديدات على المرمى'=>'Shots on Target','التسديدات خارج المرمى'=>'Shots off Target','الأخطاء'=>'Fouls',
    'البطاقات الصفراء'=>'Yellow Cards','البطاقات الحمراء'=>'Red Cards','إجمالي التمريرات'=>'Total Passes',
    'دقة التمرير'=>'Pass Accuracy','تصديات الحارس'=>'Goalkeeper Saves','غير متوفر'=>'N/A','البطولة'=>'Competition',
    'الجولة'=>'Round','تاريخ المباراة'=>'Match Date','التوقيت (المغرب)'=>'Time (Morocco)','الملعب'=>'Stadium',
    'الحكم'=>'Referee','البلد'=>'Country','المدرب:'=>'Manager:','في انتظار إعلان التشكيلة'=>'Waiting for lineups to be announced',
    'التشكيلة الأساسية'=>'Starting XI','التشكيلة الأساسية غير متوفرة'=>'Starting lineup unavailable','اللاعبون الاحتياطيون'=>'Substitutes',
    'لائحة الاحتياط غير متوفرة'=>'Substitutes unavailable','لا توجد أحداث مسجلة لهذا الفريق'=>'No events recorded for this team',
    'لا توجد أحداث مسجلة لهذه المباراة حالياً'=>'No events recorded for this match yet','هدف عكسي'=>'Own Goal',
    'ركلة جزاء ضائعة'=>'Penalty Missed','هدف من ركلة جزاء'=>'Penalty Goal','تمريرة حاسمة'=>'Assist',
    'بطاقة حمراء'=>'Red Card','بطاقة صفراء'=>'Yellow Card','تبديل'=>'Substitution','تقنية الفيديو (VAR)'=>'VAR',
    'خطة اللعب:'=>'Formation:','التشكيلة: غير متوفر'=>'Lineup: N/A','خرج بالتبديل'=>'Substituted off',
    'دخل بديلاً'=>'Substituted on','الفريق'=>'Team','النتيجة'=>'Score','ملء الشاشة'=>'Fullscreen',
    'بث مباشر'=>'Live Stream','مشغل المباراة'=>'Match Player','توقيت المغرب'=>'Morocco Time',
    'جميع الحقوق محفوظة'=>'All rights reserved','تواصل معنا'=>'Contact us'
   ];
   $html=strtr((string)$response->getContent(),$map);
   $html=str_replace('<html lang="ar" dir="rtl">','<html lang="en" dir="ltr">',$html);
   $response->setContent($html);
  }
  return $response;
 }
}