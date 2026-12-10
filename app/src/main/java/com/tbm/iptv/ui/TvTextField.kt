package com.tbm.iptv.ui

import androidx.compose.foundation.interaction.MutableInteractionSource
import androidx.compose.foundation.text.KeyboardActions
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material3.LocalTextStyle
import androidx.compose.material3.OutlinedTextFieldDefaults
import androidx.compose.material3.TextFieldColors
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.key
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.focus.FocusRequester
import androidx.compose.ui.focus.focusRequester
import androidx.compose.ui.focus.onFocusChanged
import androidx.compose.ui.graphics.Shape
import androidx.compose.ui.input.key.Key
import androidx.compose.ui.input.key.KeyEventType
import androidx.compose.ui.input.key.key
import androidx.compose.ui.input.key.onPreviewKeyEvent
import androidx.compose.ui.input.key.type
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.input.VisualTransformation

/**
 * שדה טקסט לכל האפליקציה. בטלוויזיה: מעבר עם השלט על השדה לא פותח מקלדת –
 * רק לחיצה על OK פותחת אותה. בטלפון – בדיוק כמו השדה הרגיל.
 */
@Composable
fun OutlinedTextField(
    value: String,
    onValueChange: (String) -> Unit,
    modifier: Modifier = Modifier,
    enabled: Boolean = true,
    readOnly: Boolean = false,
    textStyle: TextStyle = LocalTextStyle.current,
    label: @Composable (() -> Unit)? = null,
    placeholder: @Composable (() -> Unit)? = null,
    leadingIcon: @Composable (() -> Unit)? = null,
    trailingIcon: @Composable (() -> Unit)? = null,
    prefix: @Composable (() -> Unit)? = null,
    suffix: @Composable (() -> Unit)? = null,
    supportingText: @Composable (() -> Unit)? = null,
    isError: Boolean = false,
    visualTransformation: VisualTransformation = VisualTransformation.None,
    keyboardOptions: KeyboardOptions = KeyboardOptions.Default,
    keyboardActions: KeyboardActions = KeyboardActions.Default,
    singleLine: Boolean = false,
    maxLines: Int = if (singleLine) 1 else Int.MAX_VALUE,
    minLines: Int = 1,
    interactionSource: MutableInteractionSource? = null,
    shape: Shape = OutlinedTextFieldDefaults.shape,
    colors: TextFieldColors = OutlinedTextFieldDefaults.colors(),
) {
    if (!com.tbm.iptv.data.Device.isTv || readOnly || !enabled) {
        androidx.compose.material3.OutlinedTextField(value, onValueChange, modifier, enabled, readOnly, textStyle, label, placeholder,
            leadingIcon, trailingIcon, prefix, suffix, supportingText, isError, visualTransformation, keyboardOptions, keyboardActions,
            singleLine, maxLines, minLines, interactionSource, shape, colors)
        return
    }
    var editing by remember { mutableStateOf(false) }
    // מעבר בין מצב "דילוג" למצב "הקלדה" יוצר את השדה מחדש ומפקס אותו – כך המקלדת נפתחת רק בהקלדה
    key(editing) {
        val fr = remember { FocusRequester() }
        var hadFocus by remember { mutableStateOf(false) }
        val m = modifier
            .focusRequester(fr)
            .onFocusChanged { f ->
                if (f.isFocused) hadFocus = true
                else if (hadFocus && editing) editing = false   // יצאו מהשדה – חוזרים למצב דילוג
            }
            .onPreviewKeyEvent { ev ->
                val ok = ev.key == Key.DirectionCenter || ev.key == Key.Enter || ev.key == Key.NumPadEnter
                if (!editing && ok) { if (ev.type == KeyEventType.KeyUp) editing = true; true } else false
            }
        androidx.compose.material3.OutlinedTextField(value, onValueChange, m, enabled, !editing, textStyle, label, placeholder,
            leadingIcon, trailingIcon, prefix, suffix, supportingText, isError, visualTransformation, keyboardOptions, keyboardActions,
            singleLine, maxLines, minLines, interactionSource, shape, colors)
        if (editing) LaunchedEffect(Unit) { runCatching { fr.requestFocus() } }
    }
}
